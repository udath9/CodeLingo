import { useEffect, useState } from 'react'
import { getAchievements } from '../../api/progress.js'
import BadgeTile from '../../components/BadgeTile.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'

export default function AchievementsPage() {
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: null })

  useEffect(() => {
    let cancelled = false

    getAchievements()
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
    <>
      <header className="page-head">
        <div>
          <p className="tech-label mb-1">BADGES // ARCHIVE</p>
          <h1>Achievements</h1>
        </div>
        {state.data && (
          <span className="tag tag--lime">
            {state.data.earned_count} / {state.data.total_count} EARNED
          </span>
        )}
      </header>

      {state.status === 'loading' && <PageSpinner />}

      {state.status === 'error' && (
        <>
          <div className="alert alert-danger" role="alert">
            Could not load your badges: {state.error}
          </div>
          <button className="btn btn-primary" onClick={retry}>
            Try again
          </button>
        </>
      )}

      {state.status === 'ok' && (
        <ul className="badge-grid">
          {state.data.achievements.map((badge) => (
            <BadgeTile key={badge.id} badge={badge} />
          ))}
        </ul>
      )}
    </>
  )
}