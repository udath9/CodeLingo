import { apiFetch } from './client.js'

export const getPaths = () => apiFetch('/paths')

export const getPath = (id) => apiFetch(`/paths/${id}`)

export const getLesson = (id) => apiFetch(`/lessons/${id}`)

export const completeLesson = (id) => apiFetch(`/lessons/${id}/complete`, { method: 'POST', body: {} })