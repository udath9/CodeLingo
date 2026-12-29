import { createContext, useContext, useEffect, useMemo, useState } from 'react'
import * as authApi from '../api/auth.js'

const LAST_USER_KEY = 'codelingo:last_user'

function readCachedUser() {
  try {
    const raw = localStorage.getItem(LAST_USER_KEY)
    if (!raw) return null
    const parsed = JSON.parse(raw)
    return parsed && typeof parsed.id === 'number' ? parsed : null
  } catch {
    return null
  }
}

function writeCachedUser(user) {
  try {
    if (user) {
      localStorage.setItem(LAST_USER_KEY, JSON.stringify(user))
    } else {
      localStorage.removeItem(LAST_USER_KEY)
    }
  } catch {
    /* ignore */
  }
}

// Holds "who is logged in" for the whole app. The server session cookie is the real
// source of truth; here we only keep a copy of the user for showing the UI (and reading
// cached lessons while offline).
const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true) // true until we know if a session exists

  // On first load (and when connectivity returns), ask the server who we are.
  useEffect(() => {
    let cancelled = false

    function syncSession() {
      return authApi
        .getMe()
        .then((data) => {
          if (cancelled) return
          setUser(data.user)
          writeCachedUser(data.user)
        })
        .catch((err) => {
          if (cancelled) return
          // Only treat an explicit 401/403 from the server as logged out.
          // If the request failed because we are offline, keep the cached profile so
          // learners can still open cached lessons.
          if (err && (err.status === 401 || err.status === 403)) {
            setUser(null)
            writeCachedUser(null)
            return
          }
          const cached = readCachedUser()
          setUser(cached)
        })
    }

    syncSession().finally(() => {
      if (!cancelled) setLoading(false)
    })

    const handleOnline = () => {
      syncSession()
    }
    window.addEventListener('online', handleOnline)

    return () => {
      cancelled = true
      window.removeEventListener('online', handleOnline)
    }
  }, [])

  const value = useMemo(
    () => ({
      user,
      loading,
      async login(email, password) {
        const data = await authApi.login(email, password)
        setUser(data.user)
        writeCachedUser(data.user)
        return data.user
      },
      async register(form) {
        const data = await authApi.register(form)
        setUser(data.user)
        writeCachedUser(data.user)
        return data.user
      },
      async logout() {
        try {
          await authApi.logout()
        } finally {
          setUser(null)
          writeCachedUser(null)
        }
      },
      // Used after saving profile changes so the sidebar updates immediately.
      updateUser(nextUser) {
        setUser(nextUser)
        writeCachedUser(nextUser)
      },
      // Used after deleting your own account (the server already ended the session).
      clearUser() {
        setUser(null)
        writeCachedUser(null)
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