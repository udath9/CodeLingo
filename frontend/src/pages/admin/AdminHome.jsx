import { useEffect, useState } from 'react'
import { getAdminStats } from '../../api/admin.js'
import PageSpinner from '../../components/PageSpinner.jsx'
import { useAuth } from '../../context/AuthContext.jsx'

export default function AdminHome() {
  const { user } = useAuth()
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading', data: null, error: '' })

    getAdminStats()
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
        <p className="tech-label mb-1">01 // ADMIN CONSOLE — {user.display_name}</p>
        <h1>Platform stats</h1>
      </div>
      <span className="tag tag--lime">HOME</span>
    </div>
  )

  if (state.status === 'loading') {
    return (
      <>
        {header}
        <PageSpinner />
      </>
    )
  }

  if (state.status === 'error') {
    return (
      <>
        {header}
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load platform statistics: {state.error}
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

  const { users, learning, ai, week_start: weekStart } = state.data

  return (
    <>
      {header}

      <div className="d-flex justify-content-between align-items-center mb-3">
        <p className="tech-label mb-0">WEEK STARTING {weekStart} (ASIA/COLOMBO)</p>
        <button
          type="button"
          className="btn btn-outline-primary btn-sm"
          onClick={() => setAttempt((n) => n + 1)}
        >
          Refresh
        </button>
      </div>

      <div className="stat-grid mb-4">
        <article className="panel panel--dark">
          <p className="tech-label mb-2">REGISTERED USERS</p>
          <p className="big-number big-number--lime">{users.total}</p>
          <div className="d-flex flex-wrap gap-2 mt-3">
            <span className="tag">{users.learners} learners</span>
            <span className="tag">{users.instructors} instructors</span>
            <span className="tag tag--lime">{users.admins} admins</span>
            {users.suspended > 0 && (
              <span className="tag tag--danger">{users.suspended} suspended</span>
            )}
          </div>
        </article>

        <article className="panel panel--lime">
          <p className="tech-label mb-2">ACTIVE THIS WEEK</p>
          <p className="big-number">{users.active_this_week}</p>
          <p className="small mt-3 mb-0">Learners who earned XP since {weekStart}.</p>
        </article>

        <article className="panel">
          <p className="tech-label mb-2">LESSONS COMPLETED</p>
          <p className="big-number">{learning.lessons_completed}</p>
          <p className="small text-secondary mt-3 mb-0">
            Quizzes passed: <strong>{learning.quizzes_passed}</strong>
          </p>
        </article>

        <article className="panel">
          <p className="tech-label mb-2">EXERCISES PASSED</p>
          <p className="big-number">{learning.exercises_passed}</p>
          <p className="small text-secondary mt-3 mb-0">
            Published exercises: <strong>{learning.exercises_published}</strong>
          </p>
        </article>
      </div>

      <div className="profile-grid">
        <section className="panel">
          <p className="tech-label mb-1">CATALOG</p>
          <h2 className="h5 mb-3">Published content</h2>
          <ul className="history">
            <li>
              <span className="grow">Learning paths</span>
              <span className="tag tag--lime">{learning.paths_published}</span>
            </li>
            <li>
              <span className="grow">Lessons</span>
              <span className="tag">{learning.lessons_published}</span>
            </li>
            <li>
              <span className="grow">Quizzes</span>
              <span className="tag">{learning.quizzes_total}</span>
            </li>
            <li>
              <span className="grow">Coding exercises</span>
              <span className="tag">{learning.exercises_published}</span>
            </li>
            <li>
              <span className="grow">Achievements</span>
              <span className="tag">{learning.achievements_total}</span>
            </li>
          </ul>
        </section>

        <section className="panel">
          <p className="tech-label mb-1">AI TELEMETRY</p>
          <h2 className="h5 mb-3">AI assistant usage</h2>
          <ul className="history">
            <li>
              <span className="grow">Total AI calls</span>
              <span className="tag tag--dark">{ai.total_calls}</span>
            </li>
            <li>
              <span className="grow">Calls this month</span>
              <span className="tag tag--lime">{ai.calls_this_month}</span>
            </li>
            <li>
              <span className="grow">Input tokens</span>
              <span className="tag">{ai.input_tokens.toLocaleString()}</span>
            </li>
            <li>
              <span className="grow">Output tokens</span>
              <span className="tag">{ai.output_tokens.toLocaleString()}</span>
            </li>
          </ul>
        </section>
      </div>
    </>
  )
}