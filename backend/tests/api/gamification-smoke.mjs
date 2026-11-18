// Smoke test for XP, levels, streaks, badges, the dashboard and the leaderboard.
// Apache and MySQL must be running and the content imported (php backend\bin\import-content.php).
// Run from the repo root:  node backend/tests/api/gamification-smoke.mjs
// Lessons 2 to 5 have coding exercises, so a quiz alone no longer completes them (see exercise-smoke.mjs).
import { Client, check, finish, takeQuiz } from './lib.mjs'

const badgeNames = (rewards) => (rewards?.new_badges ?? []).map((b) => b.name).sort()

async function main() {
  const stamp = Date.now()
  const learner = new Client()

  console.log('Not logged in')
  let r = await new Client().call('GET', '/progress')
  check('GET /progress without login is 401', r.status === 401)
  r = await new Client().call('GET', '/leaderboard?scope=weekly')
  check('GET /leaderboard without login is 401', r.status === 401)

  r = await learner.call('POST', '/auth/register', {
    name: 'XP Hunter',
    display_name: `hunter${stamp}`,
    email: `hunter${stamp}@example.com`,
    password: 'Hunter-Test-123',
  })
  check('registered and logged in', r.status === 201, JSON.stringify(r.json))

  r = await learner.call('GET', '/paths')
  const pathId = r.json.data.paths[0].id
  r = await learner.call('GET', `/paths/${pathId}`)
  const lessons = r.json.data.lessons
  check('the path has 5 lessons with quizzes', lessons.length === 5 && lessons.every((l) => l.quiz_id))

  console.log('A fresh learner')
  r = await learner.call('GET', '/progress')
  let p = r.json?.data
  check('GET /progress works', r.status === 200 && !!p?.xp, JSON.stringify(r.json))
  check('0 XP, level 1, no streak', p.xp.total === 0 && p.xp.level === 1 && p.streak.current === 0 && p.streak.active_today === false)
  check('the calendar covers 30 days with no activity', p.calendar.length === 30 && p.calendar.every((d) => !d.active))
  check('"Continue learning" points to lesson 1', p.continue?.lesson_id === lessons[0].id)
  r = await learner.call('GET', '/achievements')
  check('11 badges exist and none is earned', r.json?.data?.total_count === 11 && r.json.data.earned_count === 0)

  console.log('Lesson 1: pass the quiz with 80%')
  r = await takeQuiz(learner, lessons[0].quiz_id, { wrongFirst: true })
  let rewards = r.json?.data?.rewards
  check('80% passes', r.json?.data?.attempt?.percent === 80 && r.json.data.attempt.passed === true)
  check('quiz 20 + lesson 10 + two badges (10 + 10) = 50 XP', rewards?.xp_gained === 50, JSON.stringify(rewards))
  check(
    'First Steps and Quiz Starter are earned',
    JSON.stringify(badgeNames(rewards)) === JSON.stringify(['First Steps', 'Quiz Starter'])
  )
  check('the streak starts at 1', rewards?.streak?.current === 1 && rewards.streak.increased === true)
  check('still level 1', rewards?.level === 1 && rewards.leveled_up === false)

  console.log('Retaking and repeating never pays twice')
  r = await takeQuiz(learner, lessons[0].quiz_id)
  rewards = r.json?.data?.rewards
  check(
    'a perfect retake pays only the Perfect Score badge (20 XP)',
    rewards?.xp_gained === 20 && JSON.stringify(badgeNames(rewards)) === JSON.stringify(['Perfect Score']),
    JSON.stringify(rewards)
  )
  r = await takeQuiz(learner, lessons[0].quiz_id)
  rewards = r.json?.data?.rewards
  check('doing it again pays nothing', rewards?.xp_gained === 0 && rewards.new_badges.length === 0, JSON.stringify(rewards))

  console.log('Lesson 2: a perfect quiz, but the lesson also has a coding exercise')
  r = await takeQuiz(learner, lessons[1].quiz_id)
  rewards = r.json?.data?.rewards
  check('a perfect first quiz pays 30 XP and no lesson XP yet', rewards?.xp_gained === 30, JSON.stringify(rewards))
  check('level 2 is reached at exactly 100 XP', rewards?.level === 2 && rewards.leveled_up === true)
  check('the lesson is not complete yet', r.json.data.lesson.completed === false)
  r = await learner.call('GET', `/paths/${pathId}`)
  check('lesson 3 is still locked', r.json.data.lessons[2].status === 'locked')

  console.log('The dashboard')
  r = await learner.call('GET', '/progress')
  p = r.json.data
  check('total XP 100 and level 2', p.xp.total === 100 && p.xp.level === 2, JSON.stringify(p.xp))
  check('0 XP into the level, 100 to the next', p.xp.into_level === 0 && p.xp.for_next_level === 100)
  check('streak 1 and active today', p.streak.current === 1 && p.streak.longest === 1 && p.streak.active_today === true)
  check("today's calendar cell shows the XP", p.calendar[29].active === true && p.calendar[29].xp === 100)
  check('the path is 20% done and "continue" points to lesson 2', p.paths[0].percent === 20 && p.continue?.lesson_id === lessons[1].id)
  check('2 quizzes passed and history is listed', p.quizzes.passed_count === 2 && p.quizzes.recent.length > 0 && !!p.quizzes.recent[0].lesson_title)
  check('3 badges earned', p.badges.earned_count === 3 && p.badges.recent.length === 3)

  console.log('Badges')
  r = await learner.call('GET', '/achievements')
  const list = r.json.data.achievements
  const earnedNames = list.filter((a) => a.earned).map((a) => a.name).sort()
  check(
    'the right 3 badges are earned',
    JSON.stringify(earnedNames) === JSON.stringify(['First Steps', 'Perfect Score', 'Quiz Starter']),
    JSON.stringify(earnedNames)
  )
  const level5 = list.find((a) => a.name === 'Level 5')
  check('"Level 5" shows progress 2 of 5', level5?.earned === false && level5.progress.current === 2 && level5.progress.target === 5)

  console.log('Leaderboard')
  for (const scope of ['weekly', 'alltime']) {
    r = await learner.call('GET', `/leaderboard?scope=${scope}`)
    const board = r.json?.data
    check(`${scope}: works with 1 to 20 entries`, r.status === 200 && board.entries.length >= 1 && board.entries.length <= 20)
    check(`${scope}: you are ranked with 100 XP`, Number.isInteger(board.me.rank) && board.me.rank >= 1 && board.me.xp === 100)
    check(
      `${scope}: entries only show rank, name, level and XP`,
      board.entries.every((e) => JSON.stringify(Object.keys(e).sort()) === JSON.stringify(['display_name', 'is_me', 'level', 'rank', 'xp']))
    )
    check(
      `${scope}: sorted by XP, highest first`,
      board.entries.every((e, i) => i === 0 || board.entries[i - 1].xp >= e.xp)
    )
  }
  r = await learner.call('GET', '/leaderboard?scope=bogus')
  check('an unknown scope is 422', r.status === 422)

  finish()
}

main().catch((err) => {
  console.error('Could not run the test. Is Apache running and the content imported?', err.message)
  process.exit(1)
})