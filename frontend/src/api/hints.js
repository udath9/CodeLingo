import { apiFetch } from './client.js'

// Ask for a hint (level 1, 2 or 3) about a FAILED submission. The server uses the learner's own saved code.
export const requestHint = (attemptId, level) =>
  apiFetch(`/attempts/${attemptId}/hint`, { method: 'POST', body: { level } })

// The hints the learner has already been given for an exercise.
export const getHints = (exerciseId) => apiFetch(`/exercises/${exerciseId}/hints`)