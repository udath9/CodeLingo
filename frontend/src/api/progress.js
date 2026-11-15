import { apiFetch } from './client.js'

export const getProgress = () => apiFetch('/progress')

export const getAchievements = () => apiFetch('/achievements')

export const getLeaderboard = (scope) => apiFetch(`/leaderboard?scope=${scope}`)