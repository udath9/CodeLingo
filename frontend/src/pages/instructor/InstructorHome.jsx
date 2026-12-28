import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getInstructorOverview } from '../../api/instructor.js'
import PageSpinner from '../../components/PageSpinner.jsx'
import { useAuth } from '../../context/AuthContext.jsx'

function formatUtc(timestamp) {
  if (!timestamp) return ''
  const parsed = new Date(timestamp.replace(' ', 'T') + 'Z')
  if (Number.isNaN(parsed.getTime())) return timestamp
  return parsed.toLocaleString()
}

function actionTagClass(action) {
  if (action === 'created' || action === 'published') return 'tag tag--lime'
  if (action === 'deleted') return 'tag tag--danger'
  if (action === 'unpublished') return 'tag tag--dark'
  return 'tag'
}

export default function InstructorHome() {
  const { user } = useAuth()
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading', data: null, error: '' })

    getInstructorOverview()
      .then((data) => {
        if (!cancelled) setState({ status: 'ok', data, error: '' })
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [attempt])

  const header = (
    <div className="page-head">
      <div>
        <p className="tech-label mb-1">01 // INSTRUCTOR STUDIO — {user.display_name}</p>
        <h1>Overview</h1>
      </div>
      <Link className="btn btn-primary" to="/instructor/paths">
        Manage paths &amp; lessons →
      </Link>
    </div>
  )

  if (state.status === 'loading') {
    return (
      <>
        {header}
        <PageSpinner/>
      </>
    )
  }

  if (state.status === 'error') {
    return (
      <>
        {header}
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load instructor overview: {state.error}
          </div>
          <button
            type="button"
            className="btn btn-primary"
            onClick={() => setAttempt((n) => n + 1)}
          >
            Try again
          </button>
        </div>
      </>
    )
  }

  const { summary, recent_activity: recentActivity } = state.data

  return (
    <>
      {header}

      <div className="stat-grid mb-4">
        <article className="panel panel--dark">
          <p className="tech-label mb-2">LEARNING PATHS</p>
          <p className="big-number big-number--lime">{summary.published_paths}</p>
          <p className="small text-secondary mt-3 mb-0">
            Published out of <strong>{summary.total_paths}</strong> total ({summary.own_paths} yours)
          </p>
        </article>

        <article className="panel panel--lime">
          <p className="tech-label mb-2">LESSONS</p>
          <p className="big-number">{summary.published_lessons}</p>
          <p className="small mt-3 mb-0">
            Published out of <strong>{summary.total_lessons}</strong> total ({summary.own_lessons}{' '}
            yours)
          </p>
        </article>

        <article className="panel">
          <p className="tech-label mb-2">QUIZZES</p>
          <p className="big-number">{summary.total_quizzes}</p>
          <p className="small text-secondary mt-3 mb-0">
            Open any lesson to create or edit its quiz.
          </p>
        </article>

        <article className="panel">
          <p className="tech-label mb-2">CODING EXERCISES</p>
          <p className="big-number">{summary.total_exercises}</p>
          <p className="small text-secondary mt-3 mb-0">
            {summary.own_exercises} yours · Open any lesson to manage exercises and tests.
          </p>
        </article>
      </div>

      <section className="panel">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <p className="tech-label mb-1">YOUR AUDIT TRAIL</p>
            <h2 className="h5 mb-0">Recent activity</h2>
          </div>
          <button
            type="button"
            className="btn btn-outline-primary btn-sm"
            onClick={() => setAttempt((n) => n + 1)}
          >
            Refresh
          </button>
        </div>

        {recentActivity.length === 0 ? (
          <p className="text-secondary mb-0">
            No actions logged yet. Create or update a path, lesson, quiz or exercise to see your
            history here.
          </p>
        ) : (
          <ul className="history">
            {recentActivity.map((item) => (
              <li key={item.id}>
                <span className={actionTagClass(item.action)}>{item.action}</span>
                <span className="tag">{item.entity_type}</span>
                <span className="grow">
                  {item.entity_title}
                  {item.details && (
                    <span className="d-block small text-secondary fw-normal">{item.details}</span>
                  )}
                </span>
                <span className="tech-label">{formatUtc(item.created_at)}</span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  )
}