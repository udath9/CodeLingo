import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getPath, getPaths } from '../../api/learning.js'
import PageSpinner from '../../components/PageSpinner.jsx'
import PathMap from '../../components/PathMap.jsx'
import { useAuth } from '../../context/AuthContext.jsx'

export default function LearnerHome() {
  const { user } = useAuth()
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: null })

  useEffect(() => {
    let cancelled = false

    async function load() {
      try {
        // Version 1 has a single course, so we show the first published path.
        const { paths } = await getPaths()
        if (paths.length === 0) {
          if (!cancelled) setState({ status: 'empty', data: null, error: null })
          return
        }
        const data = await getPath(paths[0].id)
        if (!cancelled) setState({ status: 'ok', data, error: null })
      } catch (err) {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      }
    }

    load()
    return () => {
      cancelled = true
    }
  }, [attempt])

  function retry() {
    setState({ status: 'loading', data: null, error: null })
    setAttempt((n) => n + 1)
  }

  const header = (
    <>
      <h1 className="h3">Hi, {user.display_name}! 👋</h1>
    </>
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
        <div className="alert alert-danger" role="alert">
          Could not load your learning path: {state.error}
        </div>
        <button className="btn btn-primary" onClick={retry}>
          Try again
        </button>
      </>
    )
  }

  if (state.status === 'empty') {
    return (
      <>
        {header}
        <p className="text-secondary">No learning paths are published yet. Check back soon!</p>
      </>
    )
  }

  const { path, lessons, next_lesson_id: nextLessonId } = state.data
  const done = lessons.filter((lesson) => lesson.status === 'completed').length
  const percent = lessons.length === 0 ? 0 : Math.round((done / lessons.length) * 100)

  return (
    <>
      {header}

      <section className="card shadow-sm mb-4">
        <div className="card-body">
          <h2 className="h5 mb-1">{path.title}</h2>
          <p className="text-secondary small mb-3">{path.description}</p>

          <div
            className="progress mb-2"
            role="progressbar"
            aria-label="Path progress"
            aria-valuenow={percent}
            aria-valuemin="0"
            aria-valuemax="100"
          >
            <div className="progress-bar" style={{ width: `${percent}%` }} />
          </div>
          <p className="small text-secondary mb-3">
            {done} of {lessons.length} lessons completed
          </p>

          {nextLessonId ? (
            <Link className="btn btn-primary btn-lg w-100" to={`/lessons/${nextLessonId}`}>
              {done === 0 ? 'Start learning' : 'Continue learning'}
            </Link>
          ) : (
            <p className="fw-semibold mb-0">🏆 You finished this path. Great work!</p>
          )}
        </div>
      </section>

      <PathMap lessons={lessons} />
    </>
  )
}