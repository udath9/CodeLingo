// Smoke test for Phase 11A: Composer Judge0 verification & compile-error self-repair.
// Run from the repo root:  node backend/tests/api/instructor-composer-verify-smoke.mjs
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

  const admin = new Client()
  r = await admin.call('POST', '/auth/login', {
    email: 'admin@codelingo.local',
    password: 'CodeLingo-dev-1',
  })
  check('admin logged in', r.status === 200)

  console.log('Create temp path & composer sessions')
  r = await instructor.call('POST', '/instructor/paths', {
    title: `Composer Verify Path ${stamp}`,
    description: 'Temporary path for composer verify smoke test.',
    difficulty_level: 'beginner',
    is_published: false,
  })
  const pathId = r.json?.data?.path?.id
  check('temp path created', r.status === 201 && typeof pathId === 'number')

  r = await instructor.call('POST', '/instructor/composer/sessions', {
    path_id: pathId,
    difficulty_level: 'beginner',
  })
  const sessionId = r.json?.data?.session?.id
  check('composer session created', r.status === 201 && typeof sessionId === 'number')

  console.log('Role & validation guards')
  r = await learner.call('POST', `/instructor/composer/sessions/${sessionId}/verify`, {})
  check('learner blocked from verify (403)', r.status === 403)

  r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/verify`, {})
  check(
    'empty draft rejected with 422 missing_reference',
    r.status === 422 && r.json?.error?.code === 'missing_reference',
    JSON.stringify(r.json)
  )

  console.log('Draft exercise via AI + verify in Judge0')
  r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/message`, {
    message:
      'Create ONLY an easy coding exercise (no lesson, no quiz) titled "Double It": read one integer n (-1000 to 1000) from stdin and print n*2. Include a working reference_solution and 3 test_inputs (typical, boundary, edge).',
  })

  if (r.status === 503 && r.json?.error?.code === 'ai_unavailable') {
    console.log(`  SKIP  Live AI unavailable (${r.json.error.message})`)
  } else if (r.status !== 200 || !r.json?.data?.session?.draft?.exercise) {
    check('AI drafted exercise + test inputs', false, JSON.stringify(r.json))
  } else {
    check('AI drafted exercise + test inputs', true)

    r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/verify`, {})
    if (r.status === 503 && r.json?.error?.code === 'judge_unavailable') {
      console.log(`  SKIP  Judge0 unavailable (${r.json.error.message})`)
    } else {
      const data = r.json?.data
      check(
        'verify returned 200 with verified outputs',
        r.status === 200 && data?.verification?.verified_count >= 1,
        JSON.stringify(r.json)
      )
      const tests = data?.session?.draft?.test_cases || []
      check(
        'surviving tests are marked verified with Judge0 expected_stdout',
        tests.length >= 1 && tests.every((t) => t.verified === true && typeof t.expected_stdout === 'string'),
        JSON.stringify(tests)
      )

      r = await admin.call('GET', `/instructor/composer/sessions/${sessionId}`)
      check(
        'last_verification persisted on session',
        r.status === 200 && r.json?.data?.session?.last_verification?.verified_count >= 1
      )
    }
  }

  console.log('Cleanup')
  await instructor.call('DELETE', `/instructor/composer/sessions/${sessionId}`)
  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('temp path cleaned up (200)', r.status === 200)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})