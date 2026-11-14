// Smoke test for paths, lessons and locking.
// Run from the repo root:  node backend/tests/api/learning-smoke.mjs
import { Client, check, finish } from './lib.mjs'

async function main() {
  const stamp = Date.now()

  console.log('Not logged in')
  let r = await new Client().call('GET', '/paths')
  check('GET /paths without login is 401', r.status === 401)

  console.log('A brand-new learner')
  const learner = new Client()
  r = await learner.call('POST', '/auth/register', {
    name: 'Path Walker',
    display_name: `walker${stamp}`,
    email: `walker${stamp}@example.com`,
    password: 'Walker-Test-123',
  })
  check('registered and logged in', r.status === 201, JSON.stringify(r.json))

  console.log('Learning paths')
  r = await learner.call('GET', '/paths')
  const paths = r.json?.data?.paths ?? []
  check('GET /paths lists at least one path', r.status === 200 && paths.length >= 1)
  const path = paths[0]
  if (!path) {
    check('a path exists (did you run seed.sql?)', false)
    return finish()
  }
  check(
    'the path has 5+ lessons and 0 completed',
    path.lesson_count >= 5 && path.completed_count === 0,
    JSON.stringify(path)
  )

  r = await learner.call('GET', `/paths/${path.id}`)
  const lessons = r.json?.data?.lessons ?? []
  check('GET /paths/{id} returns all lessons', r.status === 200 && lessons.length === path.lesson_count)
  check(
    'lesson 1 is available and the rest are locked',
    lessons[0]?.status === 'available' && lessons.slice(1).every((l) => l.status === 'locked')
  )
  check('next_lesson_id is lesson 1', r.json?.data?.next_lesson_id === lessons[0]?.id)

  console.log('Locking')
  r = await learner.call('GET', `/lessons/${lessons[1].id}`)
  check('a locked lesson cannot be opened (403)', r.status === 403 && r.json?.error?.code === 'lesson_locked')
  r = await learner.call('POST', `/lessons/${lessons[1].id}/complete`, {})
  check('a locked lesson cannot be completed (403)', r.status === 403)

  r = await learner.call('GET', `/lessons/${lessons[0].id}`)
  check('lesson 1 opens with Markdown content', r.status === 200 && (r.json?.data?.lesson?.content_md ?? '').length > 100)
  check(
    'lesson 1 has no previous lesson and points to lesson 2',
    r.json?.data?.prev_lesson_id === null && r.json?.data?.next_lesson_id === lessons[1].id
  )
  check('lesson 1 reports its quiz', r.json?.data?.has_quiz === true && typeof r.json?.data?.quiz_id === 'number')

  console.log('Bad ids')
  r = await learner.call('GET', '/lessons/99999999')
  check('an unknown lesson is 404', r.status === 404)
  r = await learner.call('GET', '/lessons/abc')
  check('a non-numeric lesson id is 404', r.status === 404)

  finish()
}

main().catch((err) => {
  console.error('Could not run the test. Is Apache running?', err.message)
  process.exit(1)
})