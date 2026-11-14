// Smoke test for quizzes. Apache and MySQL must be running and the content imported.
// Run from the repo root:  node backend/tests/api/quiz-smoke.mjs
// It uses the quiz of lesson 1 (database/content/java-beginner/01-hello-java.quiz.md).
// If you change that quiz, update correctAnswers() below.
import { Client, check, finish } from './lib.mjs'

function optionId(question, text) {
  const option = question.options.find((o) => o.text === text)
  if (!option) throw new Error(`Option not found: ${text}`)
  return option.id
}

function correctAnswers(questions) {
  const [q1, q2, q3, q4, q5] = questions
  return {
    [q1.id]: optionId(q1, 'main()'),
    [q2.id]: optionId(q2, 'It prints Hi and moves to a new line'),
    [q3.id]: ';',
    [q4.id]: 'Hi!',
    [q5.id]: [
      optionId(q5, 'Java is case sensitive.'),
      optionId(q5, 'Text is written inside double quotes.'),
      optionId(q5, 'Curly braces group code together.'),
    ],
  }
}

async function main() {
  const stamp = Date.now()
  const learner = new Client()

  let r = await learner.call('POST', '/auth/register', {
    name: 'Quiz Taker',
    display_name: `quizzer${stamp}`,
    email: `quizzer${stamp}@example.com`,
    password: 'Quizzer-Test-123',
  })
  check('registered and logged in', r.status === 201, JSON.stringify(r.json))

  r = await learner.call('GET', '/paths')
  const pathId = r.json?.data?.paths?.[0]?.id
  r = await learner.call('GET', `/paths/${pathId}`)
  let lessons = r.json?.data?.lessons ?? []
  const quizId = lessons[0]?.quiz_id
  check('lesson 1 has a quiz', lessons[0]?.has_quiz === true && typeof quizId === 'number', JSON.stringify(lessons[0]))
  check('lesson 2 has a quiz too', typeof lessons[1]?.quiz_id === 'number')

  console.log('Reading the quiz')
  r = await learner.call('GET', `/quizzes/${quizId}`)
  const quiz = r.json?.data
  check('GET /quizzes/{id} works with 5 questions', r.status === 200 && quiz?.questions?.length === 5, JSON.stringify(r.json))
  const body = JSON.stringify(r.json)
  check(
    'the response leaks no answers or explanations',
    !body.includes('is_correct') && !body.includes('accepted_answers') && !body.includes('explanation')
  )
  check('pass mark is 70 and there is no best attempt yet', quiz.quiz.pass_percent === 70 && quiz.best === null)

  console.log('Locking and bad ids')
  r = await learner.call('GET', `/quizzes/${lessons[1].quiz_id}`)
  check('the quiz of a locked lesson is refused (403)', r.status === 403 && r.json?.error?.code === 'lesson_locked')
  r = await learner.call('GET', '/quizzes/99999999')
  check('an unknown quiz is 404', r.status === 404)

  console.log('Instant feedback (check)')
  const questions = quiz.questions
  const answers = correctAnswers(questions)
  const [q1, , q3, q4, q5] = questions

  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q1.id, answer: answers[q1.id] })
  check(
    'a correct answer is marked correct, with an explanation',
    r.status === 200 && r.json.data.is_correct === true && typeof r.json.data.explanation_md === 'string'
  )
  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q1.id, answer: optionId(q1, 'run()') })
  check('a wrong answer is marked wrong', r.json?.data?.is_correct === false)
  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q3.id, answer: ' ; ' })
  check('typed answers are trimmed', r.json?.data?.is_correct === true)
  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q3.id, answer: 'SEMICOLON' })
  check('typed answers ignore capital letters', r.json?.data?.is_correct === true)
  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q3.id, answer: 'colon' })
  check('a wrong typed answer is wrong', r.json?.data?.is_correct === false)
  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q4.id, answer: 'hi!' })
  check('output prediction is checked too', r.json?.data?.is_correct === true)
  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q5.id, answer: answers[q5.id].slice(0, 2) })
  check('a partly right multi-choice answer is wrong', r.json?.data?.is_correct === false)
  r = await learner.call('POST', `/quizzes/${quizId}/check`, { question_id: q5.id, answer: answers[q5.id] })
  check('the complete multi-choice answer is right', r.json?.data?.is_correct === true)

  console.log('The lesson cannot be completed with the button')
  r = await learner.call('POST', `/lessons/${lessons[0].id}/complete`, {})
  check('a lesson with a quiz cannot be completed by clicking (409)', r.status === 409 && r.json?.error?.code === 'quiz_not_passed')

  console.log('Submitting attempts')
  r = await learner.call('POST', `/quizzes/${quizId}/submit`, {})
  check('submitting without answers is 422', r.status === 422)

  r = await learner.call('POST', `/quizzes/${quizId}/submit`, { answers: {} })
  check('empty answers score 0 and fail', r.status === 200 && r.json.data.attempt.score === 0 && r.json.data.attempt.passed === false)
  const first = r.json.data.results[0]
  check(
    'results reveal the right answers and explanations afterwards',
    r.json.data.results.length === 5 && first.correct_option_ids?.length === 1 && typeof first.explanation_md === 'string'
  )

  const threeRight = { ...answers }
  delete threeRight[q4.id]
  delete threeRight[q5.id]
  r = await learner.call('POST', `/quizzes/${quizId}/submit`, { answers: threeRight })
  check('3 of 5 right is 60% and does not pass', r.json?.data?.attempt?.percent === 60 && r.json.data.attempt.passed === false)
  check('a failed attempt does not complete the lesson', r.json?.data?.lesson?.completed === false)

  r = await learner.call('GET', `/paths/${pathId}`)
  lessons = r.json.data.lessons
  check('lesson 1 is still available and lesson 2 still locked', lessons[0].status === 'available' && lessons[1].status === 'locked')

  const fourRight = { ...answers, [q5.id]: [answers[q5.id][0]] }
  r = await learner.call('POST', `/quizzes/${quizId}/submit`, { answers: fourRight })
  check('4 of 5 right is 80% and passes', r.json?.data?.attempt?.percent === 80 && r.json.data.attempt.passed === true)
  check('it is not a perfect score', r.json.data.attempt.perfect === false)
  check(
    'passing completes the lesson and points to lesson 2',
    r.json.data.lesson.completed === true && r.json.data.lesson.next_lesson_id === lessons[1].id
  )

  r = await learner.call('GET', `/paths/${pathId}`)
  lessons = r.json.data.lessons
  check('lesson 1 is completed and lesson 2 is available', lessons[0].status === 'completed' && lessons[1].status === 'available')
  r = await learner.call('GET', `/quizzes/${lessons[1].quiz_id}`)
  check('the quiz of lesson 2 now opens (200)', r.status === 200)

  r = await learner.call('POST', `/quizzes/${quizId}/submit`, { answers })
  check('a perfect attempt is 100% and perfect', r.json?.data?.attempt?.percent === 100 && r.json.data.attempt.perfect === true)

  r = await learner.call('POST', `/quizzes/${quizId}/submit`, { answers: {} })
  check('a later bad attempt keeps the best score at 100%', r.json?.data?.best?.percent === 100)
  check('and does not undo the completed lesson', r.json?.data?.lesson?.completed === true)

  finish()
}

main().catch((err) => {
  console.error('Could not run the test. Is Apache running and the content imported?', err.message)
  process.exit(1)
})