// Smoke test for XP, levels, streaks, badges, the dashboard and the leaderboard.
// Apache and MySQL must be running and the content imported (php backend\bin\import-content.php).
// Run from the repo root:  node backend/tests/api/gamification-smoke.mjs
// The exact XP numbers follow backend/config/gamification.php and the seeded badges.
import { Client, check, finish } from './lib.mjs'

// Takes a quiz. The right answers are discovered by submitting an empty attempt first
// (the server reveals them after a submit). wrongFirst answers the first question wrongly on purpose.
async function takeQuiz(client, quizId, { wrongFirst = false } = {}) {
  const quiz = (await client.call('GET', `/quizzes/${quizId}`)).json.data
  const reveal = (await client.call('POST', `/quizzes/${quizId}/submit`, { answers: {} })).json.data.results

  const answers = {}
  for (const question of quiz.questions) {
    const row = reveal.find((r) => r.question_id === question.id)
    if (question.type === 'mcq_single') answers[question.id] = row.correct_option_ids[0]
    else if (question.type === 'mcq_multi') answers[question.id] = row.correct_option_ids
    else answers[question.id] = row.accepted_answers[0]
  }

  if (wrongFirst) {
    const first = quiz.questions[0]
    if (first.type === 'mcq_single') answers[first.id] = first.options.find((o) => o.id !== answers[first.id]).id
    else if (first.type === 'mcq_multi') answers[first.id] = []
    else answers[first.id] = 'definitely-wrong'
  }

  return client.call('POST', `/quizzes/${quizId}/submit`, { answers })
}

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

  console.log('Lessons 2 to 5: perfect quizzes')
  for (let i = 1; i < 5; i++) {
    r = await takeQuiz(learner, lessons[i].quiz_id)
    rewards = r.json?.data?.rewards
    const last = i === 4
    check(
      `lesson ${i + 1}: quiz 30 + lesson 10${last ? ' + Path Finisher 50' : ''} XP`,
      rewards?.xp_gained === (last ? 90 : 40),
      JSON.stringify(rewards)
    )
    if (i === 1) check('level 2 is reached on lesson 2', rewards.level === 2 && rewards.leveled_up === true)
    if (last) {
      check('Path Finisher is earned', JSON.stringify(badgeNames(rewards)) === JSON.stringify(['Path Finisher']))
      check('level 3 is reached on lesson 5', rewards.level === 3 && rewards.leveled_up === true)
    }
  }

  console.log('The dashboard')
  r = await learner.call('GET', '/progress')
  p = r.json.data
  check('total XP 280 and level 3', p.xp.total === 280 && p.xp.level === 3, JSON.stringify(p.xp))
  check('80 XP into the level, 100 to the next', p.xp.into_level === 80 && p.xp.for_next_level === 100)
  check('streak 1 and active today', p.streak.current === 1 && p.streak.longest === 1 && p.streak.active_today === true)
  check("today's calendar cell shows the XP", p.calendar[29].active === true && p.calendar[29].xp === 280)
  check('the path is 100% done and there is nothing to continue', p.paths[0].percent === 100 && p.continue === null)
  check('5 quizzes passed and history is listed', p.quizzes.passed_count === 5 && p.quizzes.recent.length > 0 && !!p.quizzes.recent[0].lesson_title)
  check('4 badges earned', p.badges.earned_count === 4 && p.badges.recent.length === 3)

  console.log('Badges')
  r = await learner.call('GET', '/achievements')
  const list = r.json.data.achievements
  const earnedNames = list.filter((a) => a.earned).map((a) => a.name).sort()
  check(
    'the right 4 badges are earned',
    JSON.stringify(earnedNames) === JSON.stringify(['First Steps', 'Path Finisher', 'Perfect Score', 'Quiz Starter']),
    JSON.stringify(earnedNames)
  )
  const level5 = list.find((a) => a.name === 'Level 5')
  check('"Level 5" shows progress 3 of 5', level5?.earned === false && level5.progress.current === 3 && level5.progress.target === 5)

  console.log('Leaderboard')
  for (const scope of ['weekly', 'alltime']) {
    r = await learner.call('GET', `/leaderboard?scope=${scope}`)
    const board = r.json?.data
    check(`${scope}: works with 1 to 20 entries`, r.status === 200 && board.entries.length >= 1 && board.entries.length <= 20)
    check(`${scope}: you are ranked with 280 XP`, Number.isInteger(board.me.rank) && board.me.rank >= 1 && board.me.xp === 280)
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