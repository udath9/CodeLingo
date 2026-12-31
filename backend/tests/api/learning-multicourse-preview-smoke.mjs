// Smoke test: multi-course path metadata + instructor/admin unlocked preview vs learner locking.
// Run from the repo root:  node backend/tests/api/learning-multicourse-preview-smoke.mjs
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

  console.log('Create temp published 2-lesson path')
  r = await instructor.call('POST', '/instructor/paths', {
    title: `Multi-Course Smoke Path ${stamp}`,
    description: 'Temp path verifying staff unlock vs learner lock.',
    difficulty_level: 'intermediate',
    is_published: true,
  })
  const pathId = r.json?.data?.path?.id
  check('temp published path created', r.status === 201 && typeof pathId === 'number')

  r = await instructor.call('POST', '/instructor/lessons', {
    path_id: pathId,
    title: `Temp Lesson 1 ${stamp}`,
    content_md: '## Lesson 1\n\nIntro lesson content.',
    xp_reward: 10,
    is_published: true,
  })
  const lesson1Id = r.json?.data?.lesson?.id
  check('temp lesson 1 created', r.status === 201 && typeof lesson1Id === 'number')

  r = await instructor.call('POST', '/instructor/lessons', {
    path_id: pathId,
    title: `Temp Lesson 2 ${stamp}`,
    content_md: '## Lesson 2\n\nSecond lesson locked for learners until lesson 1 is finished.',
    xp_reward: 15,
    is_published: true,
  })
  const lesson2Id = r.json?.data?.lesson?.id
  check('temp lesson 2 created', r.status === 201 && typeof lesson2Id === 'number')

  console.log('Check multi-course metadata & locking rules')
  r = await learner.call('GET', '/paths')
  const listed = (r.json?.data?.paths || []).find((p) => p.id === pathId)
  check(
    'GET /paths includes course and language metadata',
    r.status === 200 &&
      !!listed &&
      typeof listed.course_title === 'string' &&
      typeof listed.language_name === 'string' &&
      typeof listed.language_slug === 'string',
    JSON.stringify(listed)
  )

  r = await learner.call('GET', `/paths/${pathId}`)
  const learnerLessons = r.json?.data?.lessons || []
  check(
    'learner sees lesson 1 available and lesson 2 locked',
    r.status === 200 &&
      r.json?.data?.preview_unlocked === false &&
      learnerLessons[0]?.status === 'available' &&
      learnerLessons[1]?.status === 'locked',
    JSON.stringify(r.json)
  )

  r = await learner.call('GET', `/lessons/${lesson2Id}`)
  check('learner blocked from locked lesson 2 (403 lesson_locked)', r.status === 403 && r.json?.error?.code === 'lesson_locked')

  r = await instructor.call('GET', `/paths/${pathId}`)
  const staffLessons = r.json?.data?.lessons || []
  check(
    'instructor sees preview_unlocked=true and both lessons available',
    r.status === 200 &&
      r.json?.data?.preview_unlocked === true &&
      staffLessons[0]?.status === 'available' &&
      staffLessons[1]?.status === 'available',
    JSON.stringify(r.json)
  )

  r = await instructor.call('GET', `/lessons/${lesson2Id}`)
  check('instructor can open lesson 2 directly without finishing lesson 1 (200)', r.status === 200)

  console.log('Cleanup')
  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('temp path cleaned up (200)', r.status === 200)
  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})