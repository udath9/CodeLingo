// Smoke test for Instructor paths & lessons CRUD + Admin instructor history.
// Run from the repo root:  node backend/tests/api/instructor-content-smoke.mjs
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

  console.log('Role guards')
  r = await learner.call('GET', '/instructor/overview')
  check('learner blocked from /instructor/overview (403)', r.status === 403)
  r = await learner.call('GET', '/instructor/paths')
  check('learner blocked from /instructor/paths (403)', r.status === 403)
  r = await instructor.call('GET', '/admin/instructor-history')
  check('instructor blocked from /admin/instructor-history (403)', r.status === 403)

  console.log('Instructor overview and ownership on seeded path')
  r = await instructor.call('GET', '/instructor/overview')
  check(
    'GET /instructor/overview returns summary and recent_activity',
    r.status === 200 && typeof r.json?.data?.summary?.total_paths === 'number'
  )

  r = await instructor.call('GET', '/instructor/paths')
  const seededPath = r.json?.data?.paths?.find((p) => p.id === 1)
  check('seeded path 1 is readable by instructor with can_edit=false', r.status === 200 && seededPath?.can_edit === false)

  r = await instructor.call('PUT', '/instructor/paths/1', { title: 'Hacked Title' })
  check('instructor cannot edit admin-owned path 1 (403)', r.status === 403)

  console.log('Create draft path, publish, and verify learner visibility')
  const pathTitle = `Smoke Path ${stamp}`
  r = await instructor.call('POST', '/instructor/paths', {
    title: pathTitle,
    description: 'Temporary path created by smoke test.',
    difficulty_level: 'intermediate',
    is_published: false,
  })
  const pathId = r.json?.data?.path?.id
  check('instructor creates draft path (201)', r.status === 201 && typeof pathId === 'number', JSON.stringify(r.json))
  check('own path has can_edit=true', r.json?.data?.path?.can_edit === true)

  r = await learner.call('GET', '/paths')
  const learnerSeesDraft = (r.json?.data?.paths ?? []).some((p) => p.id === pathId)
  check('learner does not see draft path', !learnerSeesDraft)

  r = await instructor.call('PUT', `/instructor/paths/${pathId}`, { is_published: true })
  check('instructor publishes own path (200)', r.status === 200 && r.json?.data?.path?.is_published === true)

  r = await learner.call('GET', '/paths')
  const learnerSeesPublished = (r.json?.data?.paths ?? []).some((p) => p.id === pathId)
  check('learner sees published path', learnerSeesPublished)

  console.log('Create draft lesson, edit, publish, verify learner visibility')
  const lessonTitle = `Smoke Lesson ${stamp}`
  r = await instructor.call('POST', '/instructor/lessons', {
    path_id: pathId,
    title: lessonTitle,
    content_md: '## Hello\n\nThis is a smoke test lesson with **Markdown**.',
    xp_reward: 15,
    is_published: false,
  })
  const lessonId = r.json?.data?.lesson?.id
  check('instructor creates draft lesson (201)', r.status === 201 && typeof lessonId === 'number', JSON.stringify(r.json))

  r = await learner.call('GET', `/paths/${pathId}`)
  check('learner does not see draft lesson', (r.json?.data?.lessons ?? []).length === 0)

  r = await instructor.call('GET', `/instructor/lessons/${lessonId}`)
  check('instructor can read own draft lesson', r.status === 200 && r.json?.data?.lesson?.title === lessonTitle)

  r = await instructor.call('PUT', `/instructor/lessons/${lessonId}`, {
    title: `${lessonTitle} Edited`,
    is_published: true,
  })
  check('instructor edits and publishes own lesson (200)', r.status === 200 && r.json?.data?.lesson?.is_published === true)

  r = await learner.call('GET', `/paths/${pathId}`)
  check('learner now sees the published lesson', (r.json?.data?.lessons ?? []).length === 1)

  console.log('Admin override and activity history')
  r = await admin.call('PUT', `/instructor/lessons/${lessonId}`, { xp_reward: 20 })
  check('admin can edit instructor-owned lesson (200)', r.status === 200 && r.json?.data?.lesson?.xp_reward === 20)

  r = await admin.call('GET', `/admin/instructor-history?search=${stamp}`)
  const logs = r.json?.data?.logs ?? []
  check(
    'GET /admin/instructor-history recorded path and lesson actions',
    r.status === 200 && logs.length >= 4,
    JSON.stringify(r.json)
  )

  console.log('Cleanup (delete lesson and path)')
  r = await instructor.call('DELETE', `/instructor/lessons/${lessonId}`)
  check('instructor deletes own lesson (200)', r.status === 200)
  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('instructor deletes own path (200)', r.status === 200)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})