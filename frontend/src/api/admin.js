import { apiFetch } from './client.js'

export const getAdminStats = () => apiFetch('/admin/stats')

export function listAdminUsers({ search = '', role = '', status = '', page = 1, limit = 20 } = {}) {
  const params = new URLSearchParams()
  if (search.trim()) params.set('search', search.trim())
  if (role) params.set('role', role)
  if (status) params.set('status', status)
  params.set('page', String(page))
  params.set('limit', String(limit))

  return apiFetch(`/admin/users?${params.toString()}`)
}

export const updateAdminUser = (id, data) =>
  apiFetch(`/admin/users/${id}`, { method: 'PUT', body: data })

export const deleteAdminUser = (id) => apiFetch(`/admin/users/${id}`, { method: 'DELETE' })

export const listAdminAchievements = () => apiFetch('/admin/achievements')

export const createAdminAchievement = (data) =>
  apiFetch('/admin/achievements', { method: 'POST', body: data })

export const updateAdminAchievement = (id, data) =>
  apiFetch(`/admin/achievements/${id}`, { method: 'PUT', body: data })

export const deleteAdminAchievement = (id) =>
  apiFetch(`/admin/achievements/${id}`, { method: 'DELETE' })

export function listInstructorHistory({
  search = '',
  entity_type = '',
  action = '',
  page = 1,
  limit = 20,
} = {}) {
  const params = new URLSearchParams()
  if (search.trim()) params.set('search', search.trim())
  if (entity_type) params.set('entity_type', entity_type)
  if (action) params.set('action', action)
  params.set('page', String(page))
  params.set('limit', String(limit))

  return apiFetch(`/admin/instructor-history?${params.toString()}`)
}