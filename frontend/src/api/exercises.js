import { apiFetch } from './client.js'

export const getExercise = (id) => apiFetch(`/exercises/${id}`)

// Run = the example tests only; nothing is saved and no XP is paid.
export const runExercise = (id, code) => apiFetch(`/exercises/${id}/run`, { method: 'POST', body: { code } })

// Submit = all tests; saved as an attempt. The first pass pays XP.
export const submitExercise = (id, code) => apiFetch(`/exercises/${id}/submit`, { method: 'POST', body: { code } })