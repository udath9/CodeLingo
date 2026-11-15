import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { getProgress } from '../api/progress.js'
import { useAuth } from './AuthContext.jsx'

// Holds the learner's XP, level, streak and so on, shared by the sidebar and the pages.
// Call refresh() after something earns XP (a quiz or a lesson) to update everything at once.
const ProgressContext = createContext(null)

export function ProgressProvider({ children }) {
  const { user } = useAuth()
  const [state, setState] = useState({ status: 'idle', data: null, error: null })
  const requestId = useRef(0)

  const load = useCallback(async () => {
    const id = ++requestId.current
    try {
      const data = await getProgress()
      if (id === requestId.current) setState({ status: 'ok', data, error: null })
    } catch (err) {
      if (id === requestId.current) {
        setState((current) => ({ status: 'error', data: current.data, error: err.message }))
      }
    }
  }, [])

  const userId = user?.id ?? null

  useEffect(() => {
    if (userId === null) {
      requestId.current++ // ignore any request still in flight
      setState({ status: 'idle', data: null, error: null })
      return
    }
    setState({ status: 'loading', data: null, error: null })
    load()
  }, [userId, load])

  const value = useMemo(() => ({ ...state, refresh: load }), [state, load])

  return <ProgressContext.Provider value={value}>{children}</ProgressContext.Provider>
}

export function useProgress() {
  const context = useContext(ProgressContext)
  if (!context) throw new Error('useProgress must be used inside <ProgressProvider>')
  return context
}