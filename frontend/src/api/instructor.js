import { apiFetch } from './client.js'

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