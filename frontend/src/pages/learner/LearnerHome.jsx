import { useEffect, useMemo, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { getPath, getPaths } from '../../api/learning.js'
import PageSpinner from '../../components/PageSpinner.jsx'
import PathMap from '../../components/PathMap.jsx'
import XpBar from '../../components/XpBar.jsx'
import { useAuth } from '../../context/AuthContext.jsx'
import { useProgress } from '../../context/ProgressContext.jsx'

const LAST_PATH_KEY = 'codelingo:last_path_id'
const pad = (n) => String(n).padStart(2, '0')

function readLastPathId() {
  try {
    const raw = localStorage.getItem(LAST_PATH_KEY)
    const parsed = Number(raw)
    return Number.isInteger(parsed) && parsed > 0 ? parsed : null
  } catch {
    return null
  }
}

function writeLastPathId(id) {
  try {
    localStorage.setItem(LAST_PATH_KEY, String(id))
  } catch {
    /* ignore */
  }
}

export default function LearnerHome() {
  const { user } = useAuth()
  const { data: progress } = useProgress()
  const [searchParams, setSearchParams] = useSearchParams()

  const [catalogAttempt, setCatalogAttempt] = useState(0)
  const [catalog, setCatalog] = useState({ status: 'loading', paths: [], error: null })
  const [languageFilter, setLanguageFilter] = useState('all')
  const [selectedPathId, setSelectedPathId] = useState(null)

  const [pathAttempt, setPathAttempt] = useState(0)
  const [pathState, setPathState] = useState({ status: 'idle', data: null, error: null })

  const isStaff = user?.role === 'instructor' || user?.role === 'admin'

  // 1. Load all published paths across courses/languages.
  useEffect(() => {
    let cancelled = false
    setCatalog({ status: 'loading', paths: [], error: null })

    getPaths()
      .then(({ paths }) => {
        if (cancelled) return
        if (!Array.isArray(paths) || paths.length === 0) {
          setCatalog({ status: 'empty', paths: [], error: null })
          setSelectedPathId(null)
          return
        }

        setCatalog({ status: 'ok', paths, error: null })

        const urlId = Number(searchParams.get('path'))
        const savedId = readLastPathId()
        const initial =
          paths.find((p) => p.id === urlId) ||
          paths.find((p) => p.id === savedId) ||
          paths[0]

        setSelectedPathId(initial.id)
        writeLastPathId(initial.id)
      })
      .catch((err) => {
        if (!cancelled) setCatalog({ status: 'error', paths: [], error: err.message })
      })

    return () => {
      cancelled = true
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [catalogAttempt])

  // 2. Load the active path's lessons whenever selectedPathId changes.
  useEffect(() => {
    if (!selectedPathId) return
    let cancelled = false
    setPathState((prev) => ({ status: 'loading', data: prev.data, error: null }))

    getPath(selectedPathId)
      .then((data) => {
        if (!cancelled) setPathState({ status: 'ok', data, error: null })
      })
      .catch((err) => {
        if (!cancelled) setPathState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [selectedPathId, pathAttempt])

  const languages = useMemo(() => {
    const seen = new Map()
    for (const p of catalog.paths) {
      const slug = p.language_slug || 'other'
      if (!seen.has(slug)) {
        seen.set(slug, p.language_name || 'Programming')
      }
    }
    return Array.from(seen, ([slug, name]) => ({ slug, name }))
  }, [catalog.paths])

  const visiblePaths = useMemo(() => {
    if (languageFilter === 'all') return catalog.paths
    return catalog.paths.filter((p) => (p.language_slug || 'other') === languageFilter)
  }, [catalog.paths, languageFilter])

  function selectPath(pathId) {
    setSelectedPathId(pathId)
    writeLastPathId(pathId)
    setSearchParams({ path: String(pathId) }, { replace: true })
  }

  function handleLanguageFilter(slug) {
    setLanguageFilter(slug)
    const matching =
      slug === 'all'
        ? catalog.paths
        : catalog.paths.filter((p) => (p.language_slug || 'other') === slug)

    if (matching.length > 0 && !matching.some((p) => p.id === selectedPathId)) {
      selectPath(matching[0].id)
    }
  }

  const head = (
    <header className="page-head">
      <div>
        <p className="tech-label mb-1">
          {isStaff ? 'LEARNER VIEW // STAFF PREVIEW' : 'HOME // MISSION CONTROL'}
        </p>
        <h1>Hi, {user.display_name}</h1>
      </div>
      {isStaff && (
        <div className="d-flex flex-wrap gap-2">
          <Link className="btn btn-primary btn-sm" to="/instructor/composer">
            AI Composer
          </Link>
          <Link className="btn btn-outline-primary btn-sm" to="/instructor/paths">
            Manage Paths
          </Link>
        </div>
      )}
    </header>
  )

  if (catalog.status === 'loading') {
    return (
      <>
        {head}
        <PageSpinner />
      </>
    )
  }

  if (catalog.status === 'error') {
    return (
      <>
        {head}
        <div className="alert alert-danger" role="alert">
          Could not load learning paths: {catalog.error}
        </div>
        <button
          type="button"
          className="btn btn-primary"
          onClick={() => setCatalogAttempt((n) => n + 1)}
        >
          Try again
        </button>
      </>
    )
  }

  if (catalog.status === 'empty') {
    return (
      <>
        {head}
        <p className="text-secondary">No learning paths are published yet. Check back soon!</p>
      </>
    )
  }

  const activeData = pathState.data
  const path = activeData?.path
  const lessons = activeData?.lessons ?? []
  const nextLessonId = activeData?.next_lesson_id ?? null
  const next = lessons.find((lesson) => lesson.id === nextLessonId)
  const done = lessons.filter((lesson) => lesson.status === 'completed').length
  const percent = lessons.length === 0 ? 0 : Math.round((done / lessons.length) * 100)

  let streakNote = 'LEARN TODAY TO KEEP IT'
  if (progress?.streak.active_today) streakNote = 'LOCKED IN FOR TODAY'
  else if (progress?.streak.current === 0) streakNote = 'START A STREAK TODAY'

  return (
    <>
      {head}

      {(isStaff || activeData?.preview_unlocked) && (
        <div className="preview-banner mb-4" role="status">
          <span className="tag tag--dark">PREVIEW MODE</span>
          <span>
            All published courses, paths, lessons, quizzes and exercises are unlocked for your{' '}
            <strong>{user.role}</strong> account so you can inspect updates directly.
          </span>
        </div>
      )}

      {/* Course / Language & Path selector */}
      <section className="path-picker mb-4" aria-labelledby="courses-heading">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <p className="tech-label mb-1">COURSES &amp; TRACKS</p>
            <h2 id="courses-heading" className="h4 mb-0">
              Choose a learning path
            </h2>
          </div>

          <div className="path-lang-tabs" role="group" aria-label="Filter by programming language">
            <button
              type="button"
              className={`path-lang-tab${languageFilter === 'all' ? ' is-active' : ''}`}
              aria-pressed={languageFilter === 'all'}
              onClick={() => handleLanguageFilter('all')}
            >
              All ({catalog.paths.length})
            </button>
            {languages.map((lang) => (
              <button
                key={lang.slug}
                type="button"
                className={`path-lang-tab${languageFilter === lang.slug ? ' is-active' : ''}`}
                aria-pressed={languageFilter === lang.slug}
                onClick={() => handleLanguageFilter(lang.slug)}
              >
                {lang.name}
              </button>
            ))}
          </div>
        </div>

        <div className="path-picker-grid">
          {visiblePaths.map((p) => {
            const isSelected = p.id === selectedPathId
            const pct =
              p.lesson_count === 0 ? 0 : Math.round((p.completed_count / p.lesson_count) * 100)

            return (
              <button
                key={p.id}
                type="button"
                className={`path-card${isSelected ? ' is-selected' : ''}`}
                aria-pressed={isSelected}
                onClick={() => selectPath(p.id)}
              >
                <div className="d-flex flex-wrap align-items-center gap-2 mb-2">
                  <span className={`tag ${isSelected ? 'tag--dark' : 'tag--lime'}`}>
                    {p.language_name}
                  </span>
                  <span className="tag">{p.difficulty_level}</span>
                </div>
                <strong className="path-card__title">{p.title}</strong>
                {p.description && <p className="path-card__desc">{p.description}</p>}
                <div className="path-card__foot">
                  <span className="tech-label mb-0">
                    {p.completed_count} / {p.lesson_count} LESSONS
                  </span>
                  <span className="tech-label mb-0">{pct}%</span>
                </div>
              </button>
            )
          })}
        </div>
      </section>

      {pathState.status === 'loading' && !activeData ? (
        <PageSpinner />
      ) : pathState.status === 'error' ? (
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load this path: {pathState.error}
          </div>
          <button
            type="button"
            className="btn btn-primary"
            onClick={() => setPathAttempt((n) => n + 1)}
          >
            Try again
          </button>
        </div>
      ) : (
        path && (
          <>
            <section className="hud" aria-label="Your status">
              <div className="panel panel--dark hud-continue on-dark">
                {next ? (
                  <>
                    <div>
                      <p className="tech-label mb-2">
                        {path.language_name.toUpperCase()} // LESSON {pad(next.order_no)}
                      </p>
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
                ) : lessons.length === 0 ? (
                  <div>
                    <p className="tech-label mb-2">{path.language_name.toUpperCase()} // EMPTY</p>
                    <h2 className="hud-title">{path.title}</h2>
                    <p className="text-secondary mb-0">
                      No published lessons in this path yet.
                    </p>
                  </div>
                ) : (
                  <div>
                    <p className="tech-label mb-2">STATUS // COMPLETE</p>
                    <h2 className="hud-title">Path complete 🏆</h2>
                    <p className="text-secondary mb-0">
                      You finished {path.title}. Pick another path above to keep going.
                    </p>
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
                <div className="d-flex flex-wrap align-items-center gap-2">
                  <h2 id="path-heading" className="h3 mb-0">
                    {path.title}
                  </h2>
                  <span className="tag">{path.language_name}</span>
                  <span className="tag">{path.difficulty_level}</span>
                </div>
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

              {lessons.length === 0 ? (
                <div className="panel text-secondary">
                  No published lessons in this path yet.
                </div>
              ) : (
                <PathMap lessons={lessons} />
              )}
            </section>
          </>
        )
      )}
    </>
  )
}