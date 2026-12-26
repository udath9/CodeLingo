import { apiFetch } from './client.js'

export const updateProfile = (data) => apiFetch('/profile', { method: 'PUT', body: data })

export const changePassword = (data) => apiFetch('/profile/password', { method: 'PUT', body: data })

export const deleteAccount = (password) =>
  apiFetch('/profile', { method: 'DELETE', body: { password } })