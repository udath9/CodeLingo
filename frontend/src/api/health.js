import { apiFetch } from './client.js'

export const getHealth = () => apiFetch('/health')