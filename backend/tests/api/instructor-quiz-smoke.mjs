// Smoke test for Instructor Quiz & Question Builder API.
// Run from the repo root:  node backend/tests/api/instructor-quiz-smoke.mjs
import { Client, check, finish } from './lib.mjs'

async function main() {
  const stamp = Date.now()

  const learner = new Client()
  let r = await learner.call('POST', '/auth/register', {
    name: 'Quiz Smoke Learner',
    display_name: `qsmoke${stamp}`,
    email: `qsmoke${stamp}@example.com`,
    password: 'Quiz-Smoke-123',
  })
  check('fresh learner registered', r.status === 201, JSON.stringify(r.json))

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

  console.log('Role guards and seeded ownership')
  r = await learner.call('GET', '/instructor/lessons/1/quiz')
  check('learner blocked from instructor quiz endpoint (403)', r.status === 403)

  r = await instructor.call('GET', '/instructor/lessons/1/quiz')
  const seededQuizId = r.json?.data?.quiz?.id
  check(
    'instructor can view seeded lesson 1 quiz with can_edit=false',
    r.status === 200 && r.json?.data?.lesson?.can_edit === false && typeof seededQuizId === 'number'
  )

  r = await instructor.call('PUT', `/instructor/quizzes/${seededQuizId}`, { title: 'Hijacked' })
  check('instructor cannot edit admin-owned quiz (403)', r.status === 403)

  console.log('Create temp path + lesson owned by instructor')
  r = await instructor.call('POST', '/instructor/paths', {
    title: `Quiz Smoke Path ${stamp}`,
    description: 'Temporary path for quiz builder test.',
    difficulty_level: 'beginner',
    is_published: true,
  })
  const pathId = r.json?.data?.path?.id
  check('temp path created', r.status === 201 && typeof pathId === 'number')

  r = await instructor.call('POST', '/instructor/lessons', {
    path_id: pathId,
    title: `Quiz Smoke Lesson ${stamp}`,
    content_md: '## Quiz test\n\nTemporary lesson for testing the quiz builder.',
    xp_reward: 10,
    is_published: true,
  })
  const lessonId = r.json?.data?.lesson?.id
  check('temp lesson created', r.status === 201 && typeof lessonId === 'number')

  console.log('Quiz CRUD')
  r = await instructor.call('GET', `/instructor/lessons/${lessonId}/quiz`)
  check(
    'new lesson starts with quiz=null and can_edit=true',
    r.status === 200 && r.json?.data?.quiz === null && r.json?.data?.lesson?.can_edit === true
  )

  r = await instructor.call('POST', '/instructor/quizzes', {
    lesson_id: lessonId,
    title: `Smoke Quiz ${stamp}`,
    pass_percent: 75,
  })
  const quizId = r.json?.data?.quiz?.id
  check('POST /instructor/quizzes creates quiz (201)', r.status === 201 && typeof quizId === 'number', JSON.stringify(r.json))

  r = await instructor.call('POST', '/instructor/quizzes', {
    lesson_id: lessonId,
    title: 'Second Quiz',
    pass_percent: 70,
  })
  check('duplicate quiz on same lesson rejected (409)', r.status === 409)

  r = await instructor.call('PUT', `/instructor/quizzes/${quizId}`, {
    title: `Smoke Quiz ${stamp} Updated`,
    pass_percent: 70,
  })
  check('PUT /instructor/quizzes/{id} updates pass mark (200)', r.status === 200 && r.json?.data?.quiz?.pass_percent === 70)

  console.log('Question CRUD (all 4 types) + validation')
  r = await instructor.call('POST', `/instructor/quizzes/${quizId}/questions`, {
    type: 'mcq_single',
    prompt_md: 'Pick two correct options (invalid for single).',
    options: [
      { text: 'A', is_correct: true },
      { text: 'B', is_correct: true },
    ],
  })
  check('mcq_single with 2 correct options rejected (422)', r.status === 422 && !!r.json?.error?.fields?.options)

  r = await instructor.call('POST', `/instructor/quizzes/${quizId}/questions`, {
    type: 'output_prediction',
    prompt_md: 'No snippet here.',
    accepted_answers: ['42'],
  })
  check('output_prediction without code_snippet rejected (422)', r.status === 422 && !!r.json?.error?.fields?.code_snippet)

  // Q1: mcq_single (2 pts)
  r = await instructor.call('POST', `/instructor/quizzes/${quizId}/questions`, {
    type: 'mcq_single',
    prompt_md: 'Which keyword declares an integer?',
    points: 2,
    explanation_md: '`int` stores whole numbers.',
    options: [
      { text: 'int', is_correct: true },
      { text: 'str', is_correct: false },
    ],
  })
  const q1 = r.json?.data?.question
  check('mcq_single created and total_marks=2', r.status === 201 && r.json?.data?.quiz?.total_marks === 2)

  // Q2: mcq_multi (1 pt)
  r = await instructor.call('POST', `/instructor/quizzes/${quizId}/questions`, {
    type: 'mcq_multi',
    prompt_md: 'Select all Java loop keywords.',
    points: 1,
    options: [
      { text: 'for', is_correct: true },
      { text: 'while', is_correct: true },
      { text: 'repeat', is_correct: false },
    ],
  })
  const q2 = r.json?.data?.question
  check('mcq_multi created and total_marks=3', r.status === 201 && r.json?.data?.quiz?.total_marks === 3)

  // Q3: fill_blank (1 pt, case sensitive)
  r = await instructor.call('POST', `/instructor/quizzes/${quizId}/questions`, {
    type: 'fill_blank',
    prompt_md: 'Type the text type name (case sensitive).',
    points: 1,
    case_sensitive: true,
    accepted_answers: ['String'],
    explanation_md: '`String` starts with a capital S.',
  })
  const q3 = r.json?.data?.question
  check('fill_blank created and total_marks=4', r.status === 201 && r.json?.data?.quiz?.total_marks === 4)

  // Q4: output_prediction (1 pt)
  r = await instructor.call('POST', `/instructor/quizzes/${quizId}/questions`, {
    type: 'output_prediction',
    prompt_md: 'What does this print?',
    code_snippet: 'System.out.println(2 + 3);',
    points: 1,
    accepted_answers: ['5'],
  })
  const q4 = r.json?.data?.question
  check('output_prediction created and total_marks=5', r.status === 201 && r.json?.data?.quiz?.total_marks === 5)

  // Edit Q1 points from 2 -> 1
  r = await instructor.call('PUT', `/instructor/questions/${q1.id}`, {
    type: 'mcq_single',
    prompt_md: 'Which keyword declares a whole number?',
    points: 1,
    explanation_md: '`int` stores whole numbers.',
    options: [
      { text: 'int', is_correct: true },
      { text: 'double', is_correct: false },
    ],
  })
  const q1Updated = r.json?.data?.question
  check('PUT /instructor/questions/{id} updates question and total_marks=4', r.status === 200 && r.json?.data?.quiz?.total_marks === 4)

  console.log('End-to-end learner compatibility')
  r = await learner.call('GET', `/quizzes/${quizId}`)
  const learnerBody = JSON.stringify(r.json)
  check(
    'learner sees 4 questions with no answers leaked',
    r.status === 200 && r.json?.data?.questions?.length === 4 && !learnerBody.includes('is_correct') && !learnerBody.includes('accepted_answers')
  )

  const q1RightId = q1Updated.options.find((o) => o.is_correct).id
  const q2RightIds = q2.options.filter((o) => o.is_correct).map((o) => o.id)
  r = await learner.call('POST', `/quizzes/${quizId}/submit`, {
    answers: {
      [q1Updated.id]: q1RightId,
      [q2.id]: q2RightIds,
      [q3.id]: 'String',
      [q4.id]: '5',
    },
  })
  check(
    'learner passes the instructor-built quiz with 100% and completes lesson',
    r.status === 200 && r.json?.data?.attempt?.passed === true && r.json?.data?.attempt?.percent === 100 && r.json?.data?.lesson?.completed === true,
    JSON.stringify(r.json)
  )

  console.log('Delete question, quiz and verify admin audit log')
  r = await instructor.call('DELETE', `/instructor/questions/${q4.id}`)
  check('DELETE /instructor/questions/{id} updates total_marks=3', r.status === 200 && r.json?.data?.quiz?.total_marks === 3)

  r = await instructor.call('DELETE', `/instructor/quizzes/${quizId}`)
  check('DELETE /instructor/quizzes/{id} succeeds (200)', r.status === 200)

  r = await admin.call('GET', `/admin/instructor-history?search=Smoke%20Quiz%20${stamp}`)
  check('admin history recorded quiz events', r.status === 200 && (r.json?.data?.logs?.length ?? 0) >= 2)

  // Cleanup temp path (cascades temp lesson)
  r = await instructor.call('DELETE', `/instructor/paths/${pathId}`)
  check('temp path cleaned up (200)', r.status === 200)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})