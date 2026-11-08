import { useEffect, useState } from 'react'
import { getHealth } from './api/health.js'

export default function App() {
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: null })

  useEffect(() => {
    let cancelled = false

    getHealth()
      .then((data) => {
        if (!cancelled) setState({ status: 'ok', data, error: null })
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [attempt])

  function retry() {
    setState({ status: 'loading', data: null, error: null })
    setAttempt((n) => n + 1)
  }

  return (
    <main className="container py-5 app-shell">
      <h1 className="display-5 fw-bold">CodeLingo</h1>
      <p className="text-secondary">Learn Java, one small win at a time.</p>

      <section className="card shadow-sm mt-4" aria-live="polite">
        <div className="card-body">
          <h2 className="h5 card-title">API connection</h2>

          {state.status === 'loading' && <p className="mb-0">Checking the server…</p>}

          {state.status === 'ok' && (
            <>
              <p className="text-success fw-semibold">The API is up ✔</p>
              <pre className="bg-light p-3 rounded mb-0">
                {JSON.stringify(state.data, null, 2)}
              </pre>
            </>
          )}

          {state.status === 'error' && (
            <>
              <p className="text-danger">Could not reach the API: {state.error}</p>
              <button className="btn btn-primary" onClick={retry}>
                Try again
              </button>
            </>
          )}
        </div>
      </section>
    </main>
  )
}