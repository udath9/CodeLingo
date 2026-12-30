// Smoke test for Phase 10B: AI Curriculum Composer session & chat API.
// Run from the repo root:  node backend/tests/api/instructor-composer-smoke.mjs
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

  console.log('Role & ownership guards')
  r = await learner.call('GET', '/instructor/composer/sessions')
  check('learner blocked from composer sessions (403)', r.status === 403)

  r = await learner.call('POST', '/instructor/composer/sessions', { path_id: 1 })
  check('learner blocked from creating composer session (403)', r.status === 403)

  r = await instructor.call('POST', '/instructor/composer/sessions', { path_id: 1 })
  check('instructor blocked from composing in admin-owned path 1 (403)', r.status === 403)

  console.log('Create temp path, lesson and composer sessions')
  r = await instructor.call('POST', '/instructor/paths', {
    title: `Composer Smoke Path ${stamp}`,
    description: 'Temporary path for composer smoke test.',
    difficulty_level: 'beginner',
    is_published: false,
  })
  const pathId = r.json?.data?.path?.id
  check('temp path created', r.status === 201 && typeof pathId === 'number')

  r = await instructor.call('POST', '/instructor/lessons', {
    path_id: pathId,
    title: `Seeded Draft Lesson ${stamp}`,
    content_md: '## Loops\n\nExisting lesson content to load into the composer.',
    xp_reward: 15,
    is_published: false,
  })
  const lessonId = r.json?.data?.lesson?.id
  check('temp lesson created', r.status === 201 && typeof lessonId === 'number')

  r = await instructor.call('POST', '/instructor/composer/sessions', {
    path_id: pathId,
    difficulty_level: 'intermediate',
  })
  const sessionId = r.json?.data?.session?.id
  check(
    'new blank composer session created (201)',
    r.status === 201 &&
      typeof sessionId === 'number' &&
      r.json?.data?.session?.difficulty_level === 'intermediate' &&
      r.json?.data?.session?.status === 'drafting',
    JSON.stringify(r.json)
  )

  r = await instructor.call('POST', '/instructor/composer/sessions', {
    path_id: pathId,
    target_lesson_id: lessonId,
  })
  const editSessionId = r.json?.data?.session?.id
  check(
    'existing lesson loaded into composer draft',
    r.status === 201 && r.json?.data?.session?.draft?.lesson?.title === `Seeded Draft Lesson ${stamp}`,
    JSON.stringify(r.json)
  )

  r = await instructor.call('GET', '/instructor/composer/sessions')
  check(
    'instructor session list includes created session',
    r.status === 200 && (r.json?.data?.sessions || []).some((s) => s.id === sessionId)
  )

  r = await admin.call('GET', `/instructor/composer/sessions/${sessionId}`)
  check('admin can inspect instructor session (200)', r.status === 200)

  r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/message`, {
    message: 'a',
  })
  check('too-short message rejected (422)', r.status === 422 && !!r.json?.error?.fields?.message)

  console.log('Live AI draft patching')
  r = await instructor.call('POST', `/instructor/composer/sessions/${sessionId}/message`, {
    message:
      'Create a very short lesson on integer doubling with 2 mcq_single quiz questions, 1 easy coding exercise (read integer n and print n*2) with a working reference solution, and 3 test inputs (typical, boundary, edge).',
  })

  if (r.status === 503 && r.json?.error?.code === 'ai_unavailable') {
    console.log(`  SKIP  Live AI unavailable (${r.json.error.message})`)
  } else {
    const data = r.json?.data
    check(
      'AI composer returned 200 with patched draft',
      r.status === 200 &&
        !!data?.assistant_message?.text &&
        Array.isArray(data?.updated_sections) &&
        data.updated_sections.length >= 1,
      JSON.stringify(r.json)
    )
    const testCases = data?.session?.draft?.test_cases || []
    check(
      'AI-proposed test cases never store guessed expected_stdout',
      testCases.every((t) => t.expected_stdout === null && t.verified === false),
      JSON.stringify(testCases)
    )
  }

  console.log('Cleanup')
  r = await instructor.call('DELETE', `/instructor/composer/sessions/${sessionId}`)
  check('session deleted (200)', r.status === 200)

  r = await instructor.call('GET', `/instructor/composer/sessions/${sessionId}`)
  check('deleted session returns 404', r.status === 404)

  await instructor.call('DELETE', `/instructor/composer/sessions/${editSessionId}`)
  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('temp path cleaned up (200)', r.status === 200)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})