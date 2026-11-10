import { apiFetch } from './client.js'

export const getMe = () => apiFetch('/auth/me')

export const login = (email, password) =>
  apiFetch('/auth/login', { method: 'POST', body: { email, password } })

export const register = (data) => apiFetch('/auth/register', { method: 'POST', body: data })

export const logout = () => apiFetch('/auth/logout', { method: 'POST' })