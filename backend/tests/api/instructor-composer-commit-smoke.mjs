// Smoke test for Phase 11B: Composer transactional commit & publish API.
// Run from the repo root:  node backend/tests/api/instructor-composer-commit-smoke.mjs
import { Client, check, finish } from './lib.mjs'

async function main() {
  const stamp = Date.now()

  const learner = new Client()
  let r = await learner.call('POST', '/auth/login', {
    email: 'learner@codelingo.local',
    password: 'CodeLingo-dev-1',
  })
  check('learner logged in', r.status === 200)

  const instructor = new Client()
  r = await instructor.call('POST', '/auth/login', {
    email: 'instructor@codelingo.local',
    password: 'CodeLingo-dev-1',
  })
  check('instructor logged in', r.status === 200)

  console.log('Create temp path & composer session')
  r = await instructor.call('POST', '/instructor/paths', {
    title: `Composer Commit Path ${stamp}`,
    description: 'Temporary path for composer commit smoke test.',
    difficulty_level: 'beginner',
    is_published: true,
  })
  const pathId = r.json?.data?.path?.id
  check('temp published path created', r.status === 201 && typeof pathId === 'number')

  r = await instructor.call('POST', '/instructor/composer/sessions', {
    path_id: pathId,
    difficulty_level: 'beginner',
  })
  const sessionId = r.json?.data?.session?.id
  check('composer session created', r.status === 201 && typeof sessionId === 'number')

  console.log('Role & validation guards')
  r = await learner.call('POST', `/instructor/composer/sessions/${sessionId}/commit`, { publish: false })
  check('learner blocked from commit (403)', r.status === 403)

  r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/commit`, { publish: 'yes' })
  check(
    'non-boolean publish rejected (422)',
    r.status === 422 && !!r.json?.error?.fields?.publish,
    JSON.stringify(r.json)
  )

  r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/commit`, { publish: false })
  check(
    'empty draft rejected with 422 missing_lesson',
    r.status === 422 && r.json?.error?.code === 'missing_lesson',
    JSON.stringify(r.json)
  )

  console.log('Draft bundle via AI, guard publish, commit draft, then update in place')
  r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/message`, {
    message:
      'Create a short beginner lesson titled "Multiply by Two" with 1 mcq_single quiz question, 1 easy coding exercise (read one integer n and print n*2) with a working reference solution, and 3 test_inputs (typical, boundary, edge).',
  })

  if (r.status === 503 && r.json?.error?.code === 'ai_unavailable') {
    console.log(`  SKIP  Live AI unavailable (${r.json.error.message})`)
  } else if (r.status !== 200 || !r.json?.data?.session?.draft?.lesson) {
    check('AI drafted full bundle', false, JSON.stringify(r.json))
  } else {
    check('AI drafted full bundle', true)

    const hasExercise = !!r.json?.data?.session?.draft?.exercise
    if (hasExercise) {
      r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/commit`, { publish: true })
      check(
        'publish blocked before Judge0 verification (422)',
        r.status === 422 &&
          ['insufficient_tests', 'verification_required', 'unverified_tests', 'missing_reference'].includes(
            r.json?.error?.code
          ),
        JSON.stringify(r.json)
      )
    }

    r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/commit`, { publish: false })
    const lessonId = r.json?.data?.committed?.lesson_id
    check(
      'save as draft committed transactionally (200)',
      r.status === 200 &&
        r.json?.data?.published === false &&
        r.json?.data?.action === 'created' &&
        typeof lessonId === 'number' &&
        r.json?.data?.session?.status === 'committed',
      JSON.stringify(r.json)
    )

    if (typeof lessonId === 'number') {
      r = await learner.call('GET', `/lessons/${lessonId}`)
      check('learner cannot view unpublished draft lesson (404)', r.status === 404)

      r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/commit`, { publish: false })
      check(
        'repeat commit updates same lesson in place instead of duplicating',
        r.status === 200 &&
          r.json?.data?.action === 'updated' &&
          r.json?.data?.committed?.lesson_id === lessonId,
        JSON.stringify(r.json)
      )

      if (hasExercise) {
        r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/verify`, {})
        if (r.status === 503 && r.json?.error?.code === 'judge_unavailable') {
          console.log(`  SKIP  Judge0 unavailable — skipping live publish check`)
        } else if (r.status === 200 && r.json?.data?.verification?.verified_count >= 3) {
          r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/commit`, { publish: true })
          const exId = r.json?.data?.committed?.exercise_id
          check(
            'verified bundle published (200)',
            r.status === 200 &&
              r.json?.data?.published === true &&
              r.json?.data?.committed?.approved_test_count >= 3,
            JSON.stringify(r.json)
          )

          r = await learner.call('GET', `/lessons/${lessonId}`)
          check('learner can now view published lesson (200)', r.status === 200)

          if (typeof exId === 'number') {
            r = await learner.call('GET', `/exercises/${exId}`)
            check(
              'learner exercise view never leaks reference_solution',
              r.status === 200 && !('reference_solution' in (r.json?.data?.exercise || {}))
            )
          }
        } else {
          console.log(`  SKIP  Fewer than 3 verified tests returned (${JSON.stringify(r.json?.data?.verification || r.json)})`)
        }
      }
    }
  }

  console.log('Cleanup')
  await instructor.call('DELETE', `/instructor/composer/sessions/${sessionId}`)
  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('temp path and committed bundle cleaned up (200)', r.status === 200)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})