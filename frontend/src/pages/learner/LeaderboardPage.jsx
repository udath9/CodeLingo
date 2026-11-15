import { useEffect, useState } from 'react'
import { getLeaderboard } from '../../api/progress.js'
import PageSpinner from '../../components/PageSpinner.jsx'

export default function LeaderboardPage() {
  const [scope, setScope] = useState('weekly')
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: null })

  useEffect(() => {
    let cancelled = false

    setState({ status: 'loading', data: null, error: null })
    getLeaderboard(scope)
      .then((data) => {
        if (!cancelled) setState({ status: 'ok', data, error: null })
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [scope, attempt])

  const board = state.data
  const meInList = board?.entries.some((entry) => entry.is_me)

  return (
    <>
      <header className="page-head">
        <div>
          <p className="tech-label mb-1">RANKS // LEADERBOARD</p>
          <h1>Top learners</h1>
        </div>
        <div className="seg" role="group" aria-label="Leaderboard period">
          <button type="button" aria-pressed={scope === 'weekly'} onClick={() => setScope('weekly')}>
            Weekly
          </button>
          <button type="button" aria-pressed={scope === 'alltime'} onClick={() => setScope('alltime')}>
            All-time
          </button>
        </div>
      </header>

      {state.status === 'loading' && <PageSpinner />}

      {state.status === 'error' && (
        <>
          <div className="alert alert-danger" role="alert">
            Could not load the leaderboard: {state.error}
          </div>
          <button className="btn btn-primary" onClick={() => setAttempt((n) => n + 1)}>
            Try again
          </button>
        </>
      )}

      {state.status === 'ok' && (
        <>
          <p className="tech-label">
            {scope === 'weekly'
              ? `WEEK STARTED ${new Date(board.since).toLocaleDateString(undefined, { day: '2-digit', month: 'short' })} · RESETS EVERY MONDAY`
              : 'ALL-TIME XP'}
          </p>

          {board.entries.length === 0 ? (
            <div className="panel">
              <p className="mb-0">Nobody has earned XP in this period yet. Be the first!</p>
            </div>
          ) : (
            <ol className="board">
              {board.entries.map((entry, index) => (
                <li
                  key={`${entry.rank}-${entry.display_name}`}
                  className={`board-row${entry.rank === 1 ? ' is-first' : ''}${entry.is_me ? ' is-me' : ''}`}
                >
                  <span className="board-rank">{String(entry.rank).padStart(2, '0')}</span>
                  <span className="board-name">
                    {entry.display_name}
                    {entry.is_me && ' (you)'}
                  </span>
                  <span className="board-xp">{entry.xp} XP</span>
                  <span className="tag align-self-start" style={{ width: 'fit-content' }}>
                    LVL {entry.level}
                  </span>
                </li>
              ))}
            </ol>
          )}

          <div className="panel panel--lime mt-4">
            {board.me.hidden && (
              <p className="mb-0 fw-semibold">You are hidden from the leaderboard. You can change this on your profile page later.</p>
            )}
            {!board.me.hidden && board.me.rank === null && (
              <p className="mb-0 fw-semibold">Earn some XP {scope === 'weekly' ? 'this week' : ''} to enter the leaderboard.</p>
            )}
            {!board.me.hidden && board.me.rank !== null && (
              <p className="mb-0 fw-semibold">
                YOUR RANK: #{board.me.rank} · {board.me.xp} XP{meInList ? '' : ' (outside the top 20)'}
              </p>
            )}
          </div>
          <p className="tech-label mt-3">ONLY DISPLAY NAME AND LEVEL ARE SHOWN TO OTHER LEARNERS.</p>
        </>
      )}
    </>
  )
}