import { apiFetch } from './client.js'

export const getQuiz = (id) => apiFetch(`/quizzes/${id}`)

// Instant feedback for one question. It is not saved; the final submit decides the score.
export const checkAnswer = (quizId, questionId, answer) =>
  apiFetch(`/quizzes/${quizId}/check`, { method: 'POST', body: { question_id: questionId, answer } })

// Sends every answer at once. The server grades it, saves the attempt and returns the results.
export const submitQuiz = (quizId, answers) =>
  apiFetch(`/quizzes/${quizId}/submit`, { method: 'POST', body: { answers } })