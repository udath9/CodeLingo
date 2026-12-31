import { apiFetch } from './client.js'

// Overview, paths & lessons
export const getInstructorOverview = () => apiFetch('/instructor/overview')

export const listInstructorPaths = () => apiFetch('/instructor/paths')

export const createInstructorPath = (data) =>
  apiFetch('/instructor/paths', { method: 'POST', body: data })

export const updateInstructorPath = (id, data) =>
  apiFetch(`/instructor/paths/${id}`, { method: 'PUT', body: data })

export const deleteInstructorPath = (id) =>
  apiFetch(`/instructor/paths/${id}`, { method: 'DELETE' })

export const listInstructorPathLessons = (pathId) =>
  apiFetch(`/instructor/paths/${pathId}/lessons`)

export const getInstructorLesson = (lessonId) => apiFetch(`/instructor/lessons/${lessonId}`)

export const createInstructorLesson = (data) =>
  apiFetch('/instructor/lessons', { method: 'POST', body: data })

export const updateInstructorLesson = (lessonId, data) =>
  apiFetch(`/instructor/lessons/${lessonId}`, { method: 'PUT', body: data })

export const deleteInstructorLesson = (lessonId) =>
  apiFetch(`/instructor/lessons/${lessonId}`, { method: 'DELETE' })

// Quizzes & questions
export const getInstructorLessonQuiz = (lessonId) =>
  apiFetch(`/instructor/lessons/${lessonId}/quiz`)

export const createInstructorQuiz = (data) =>
  apiFetch('/instructor/quizzes', { method: 'POST', body: data })

export const updateInstructorQuiz = (quizId, data) =>
  apiFetch(`/instructor/quizzes/${quizId}`, { method: 'PUT', body: data })

export const deleteInstructorQuiz = (quizId) =>
  apiFetch(`/instructor/quizzes/${quizId}`, { method: 'DELETE' })

export const createInstructorQuestion = (quizId, data) =>
  apiFetch(`/instructor/quizzes/${quizId}/questions`, { method: 'POST', body: data })

export const updateInstructorQuestion = (questionId, data) =>
  apiFetch(`/instructor/questions/${questionId}`, { method: 'PUT', body: data })

export const deleteInstructorQuestion = (questionId) =>
  apiFetch(`/instructor/questions/${questionId}`, { method: 'DELETE' })

// Coding exercises, test cases & AI test generation
export const listInstructorLessonExercises = (lessonId) =>
  apiFetch(`/instructor/lessons/${lessonId}/exercises`)

export const getInstructorExercise = (exerciseId) =>
  apiFetch(`/instructor/exercises/${exerciseId}`)

export const createInstructorExercise = (data) =>
  apiFetch('/instructor/exercises', { method: 'POST', body: data })

export const updateInstructorExercise = (exerciseId, data) =>
  apiFetch(`/instructor/exercises/${exerciseId}`, { method: 'PUT', body: data })

export const deleteInstructorExercise = (exerciseId) =>
  apiFetch(`/instructor/exercises/${exerciseId}`, { method: 'DELETE' })

export const createInstructorTest = (exerciseId, data) =>
  apiFetch(`/instructor/exercises/${exerciseId}/tests`, { method: 'POST', body: data })

export const updateInstructorTest = (testId, data) =>
  apiFetch(`/instructor/tests/${testId}`, { method: 'PUT', body: data })

export const deleteInstructorTest = (testId) =>
  apiFetch(`/instructor/tests/${testId}`, { method: 'DELETE' })

export const validateInstructorReference = (exerciseId, scope = 'all') =>
  apiFetch(`/instructor/exercises/${exerciseId}/validate-reference`, {
    method: 'POST',
    body: { scope },
  })

export const publishInstructorExercise = (exerciseId) =>
  apiFetch(`/instructor/exercises/${exerciseId}/publish`, { method: 'POST', body: {} })

export const unpublishInstructorExercise = (exerciseId) =>
  apiFetch(`/instructor/exercises/${exerciseId}/unpublish`, { method: 'POST', body: {} })

export const generateInstructorTests = (exerciseId, data) =>
  apiFetch(`/instructor/exercises/${exerciseId}/generate-tests`, {
    method: 'POST',
    body: data,
  })

// AI Curriculum Composer (Phase 10–12)
export const listComposerSessions = () => apiFetch('/instructor/composer/sessions')

export const createComposerSession = (data) =>
  apiFetch('/instructor/composer/sessions', { method: 'POST', body: data })

export const getComposerSession = (sessionId) =>
  apiFetch(`/instructor/composer/sessions/${sessionId}`)

export const deleteComposerSession = (sessionId) =>
  apiFetch(`/instructor/composer/sessions/${sessionId}`, { method: 'DELETE' })

export const sendComposerMessage = (sessionId, message) =>
  apiFetch(`/instructor/composer/sessions/${sessionId}/message`, {
    method: 'POST',
    body: { message },
  })

export const verifyComposerSession = (sessionId) =>
  apiFetch(`/instructor/composer/sessions/${sessionId}/verify`, {
    method: 'POST',
    body: {},
  })

export const commitComposerSession = (sessionId, publish = false) =>
  apiFetch(`/instructor/composer/sessions/${sessionId}/commit`, {
    method: 'POST',
    body: { publish },
  })