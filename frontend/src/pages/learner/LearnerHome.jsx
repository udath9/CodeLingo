import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { getPath, getPaths } from '../../api/learning.js'
import PageSpinner from '../../components/PageSpinner.jsx'
import PathMap from '../../components/PathMap.jsx'
import XpBar from '../../components/XpBar.jsx'
import { useAuth } from '../../context/AuthContext.jsx'
import { useProgress } from '../../context/ProgressContext.jsx'

const pad = (n) => String(n).padStart(2, '0')

export default function LearnerHome() {
  const { user } = useAuth()
  const { data: progress } = useProgress()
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

  const head = (
    <header className="page-head">
      <div>
        <p className="tech-label mb-1">HOME // MISSION CONTROL</p>
        <h1>Hi, {user.display_name}</h1>
      </div>
    </header>
  )

  if (state.status === 'loading') {
    return (
      <>
        {head}
        <PageSpinner />
      </>
    )
  }

  if (state.status === 'error') {
    return (
      <>
        {head}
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
        {head}
        <p className="text-secondary">No learning paths are published yet. Check back soon!</p>
      </>
    )
  }

  const { path, lessons, next_lesson_id: nextLessonId } = state.data
  const next = lessons.find((lesson) => lesson.id === nextLessonId)
  const done = lessons.filter((lesson) => lesson.status === 'completed').length
  const percent = lessons.length === 0 ? 0 : Math.round((done / lessons.length) * 100)

  let streakNote = 'LEARN TODAY TO KEEP IT'
  if (progress?.streak.active_today) streakNote = 'LOCKED IN FOR TODAY'
  else if (progress?.streak.current === 0) streakNote = 'START A STREAK TODAY'

  return (
    <>
      {head}

      <section className="hud" aria-label="Your status">
        <div className="panel panel--dark hud-continue on-dark">
          {next ? (
            <>
              <div>
                <p className="tech-label mb-2">NEXT // LESSON {pad(next.order_no)}</p>
                <h2 className="hud-title">{next.title}</h2>
                <p className="text-secondary">
                  {path.title} · {done} of {lessons.length} lessons done
                </p>
              </div>
              <div>
                <Link className="btn btn-primary btn-lg" to={`/lessons/${next.id}`}>
                  {done === 0 ? 'Start learning' : 'Resume'} →
                </Link>
              </div>
            </>
          ) : (
            <div>
              <p className="tech-label mb-2">STATUS // COMPLETE</p>
              <h2 className="hud-title">Path complete 🏆</h2>
              <p className="text-secondary mb-0">You finished {path.title}. More lessons are coming.</p>
            </div>
          )}
        </div>

        <div className="panel">
          <p className="tech-label mb-1">LEVEL</p>
          <p className="big-number mb-3">{progress ? progress.xp.level : '–'}</p>
          {progress && <XpBar xp={progress.xp} />}
        </div>

        <div className="panel panel--lime panel--tilt">
          <p className="tech-label mb-1">STREAK // DAYS</p>
          <p className="big-number mb-2">{progress ? progress.streak.current : '–'}</p>
          <p className="tech-label mb-0">{streakNote}</p>
        </div>
      </section>

      <section aria-labelledby="path-heading">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <h2 id="path-heading" className="h3 mb-0">
            {path.title}
          </h2>
          <span className="tag tag--lime">{percent}% COMPLETE</span>
        </div>
        <div
          className="progress mb-4"
          role="progressbar"
          aria-label="Path progress"
          aria-valuenow={percent}
          aria-valuemin="0"
          aria-valuemax="100"
        >
          <div className="progress-bar" style={{ width: `${percent}%` }} />
        </div>

        <PathMap lessons={lessons} />
      </section>
    </>
  )
}