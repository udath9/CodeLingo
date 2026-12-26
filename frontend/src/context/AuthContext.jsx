import { createContext, useContext, useEffect, useMemo, useState } from 'react'
import * as authApi from '../api/auth.js'

// Holds "who is logged in" for the whole app. The server session cookie is the real
// source of truth; here we only keep a copy of the user for showing the UI.
const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true) // true until we know if a session exists

  // On first load (and after a page refresh), ask the server who we are.
  useEffect(() => {
    let cancelled = false

    authApi
      .getMe()
      .then((data) => {
        if (!cancelled) setUser(data.user)
      })
      .catch(() => {
        if (!cancelled) setUser(null) // 401 simply means "not logged in"
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [])

  const value = useMemo(
    () => ({
      user,
      loading,
      async login(email, password) {
        const data = await authApi.login(email, password)
        setUser(data.user)
        return data.user
      },
      async register(form) {
        const data = await authApi.register(form)
        setUser(data.user)
        return data.user
      },
      async logout() {
        try {
          await authApi.logout()
        } finally {
          setUser(null)
        }
      },
      // Used after saving profile changes so the sidebar updates immediately.
      updateUser(nextUser) {
        setUser(nextUser)
      },
      // Used after deleting your own account (the server already ended the session).
      clearUser() {
        setUser(null)
      },
    }),
    [user, loading]
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  const context = useContext(AuthContext)
  if (!context) throw new Error('useAuth must be used inside <AuthProvider>')
  return context
}