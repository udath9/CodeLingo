import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import {
  commitComposerSession,
  createComposerSession,
  deleteComposerSession,
  getComposerSession,
  listComposerSessions,
  listInstructorPathLessons,
  listInstructorPaths,
  sendComposerMessage,
  verifyComposerSession,
} from '../../api/instructor.js'
import ComposerPreviewPane from '../../components/composer/ComposerPreviewPane.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'
import { useAuth } from '../../context/AuthContext.jsx'
import { useOnlineStatus } from '../../hooks/useOnlineStatus.js'
import '../../styles/composer.css'

const DIFFICULTY_OPTIONS = ['beginner', 'intermediate', 'advanced']
const MIN_PUBLISH_TESTS = 3

const QUICK_PROMPTS = [
  {
    label: 'Draft lesson',
    text: 'Draft a clear lesson covering the core concept with short runnable examples and a quick summary.',
  },
  {
    label: 'Add 4 quiz questions',
    text: 'Add 4 diverse quiz questions (mix of mcq_single, fill_blank, and output_prediction) with explanations.',
  },
  {
    label: 'Add exercise + tests',
    text: 'Add a practical coding exercise with starter code, a working reference solution, and 4 test inputs (typical, boundary, edge, tricky).',
  },
  {
    label: 'Make harder',
    text: 'Increase the rigor of the quiz distractors and coding exercise edge cases while keeping requirements unambiguous.',
  },
  {
    label: 'Simplify wording',
    text: 'Simplify the lesson explanations and instructions so they are easier to follow without losing technical accuracy.',
  },
]

function firstTabForSections(sections = []) {
  if (sections.includes('lesson')) return 'lesson'
  if (sections.includes('quiz')) return 'quiz'
  if (sections.includes('exercise')) return 'exercise'
  if (sections.includes('test_cases')) return 'tests'
  return null
}

function defaultTabForDraft(draft = {}) {
  if (draft.lesson) return 'lesson'
  if (draft.quiz) return 'quiz'
  if (draft.exercise) return 'exercise'
  if (Array.isArray(draft.test_cases) && draft.test_cases.length > 0) return 'tests'
  return 'lesson'
}

function formatUpdated(raw) {
  if (!raw || typeof raw !== 'string') return ''
  return raw.slice(0, 16)
}

function evaluatePublishReadiness(session) {
  const draft = session?.draft || {}
  const verification = session?.last_verification || null
  const tests = Array.isArray(draft.test_cases) ? draft.test_cases : []
  const blockers = []

  if (!draft.lesson) {
    blockers.push('Add lesson content')
  }
  if (draft.quiz && (!Array.isArray(draft.quiz.questions) || draft.quiz.questions.length === 0)) {
    blockers.push('Add at least 1 quiz question or remove the quiz')
  }
  if (draft.exercise) {
    if (!String(draft.exercise.reference_solution || '').trim()) {
      blockers.push('Add a reference solution')
    }
    if (tests.length < MIN_PUBLISH_TESTS) {
      blockers.push(`Add at least ${MIN_PUBLISH_TESTS} test cases`)
    }
    const langMatches =
      !verification?.language_slug || verification.language_slug === session?.language_slug
    const verificationClean =
      Boolean(verification) && verification.compile_output == null && langMatches
    if (!verificationClean) {
      blockers.push('Run Verify in Sandbox (Judge0)')
    } else if (!tests.every((t) => t.verified === true && typeof t.expected_stdout === 'string')) {
      blockers.push('Re-verify updated test cases in Judge0')
    }
  }

  return {
    canSaveDraft: Boolean(draft.lesson),
    canVerify: Boolean(draft.exercise?.reference_solution?.trim()) && tests.length > 0,
    canPublish: blockers.length === 0,
    blockers,
  }
}

export default function InstructorComposerPage() {
  const { sessionId } = useParams()
  const navigate = useNavigate()
  const { user } = useAuth()
  const isOnline = useOnlineStatus()

  // Context setup & saved sessions list
  const [paths, setPaths] = useState([])
  const [pathsLoading, setPathsLoading] = useState(true)
  const [sessions, setSessions] = useState([])
  const [sessionsLoading, setSessionsLoading] = useState(false)
  const [selectedPathId, setSelectedPathId] = useState('')
  const [selectedLessonId, setSelectedLessonId] = useState('')
  const [difficultyLevel, setDifficultyLevel] = useState('beginner')
  const [pathLessons, setPathLessons] = useState([])
  const [lessonsLoading, setLessonsLoading] = useState(false)
  const [creating, setCreating] = useState(false)

  // Active session & UI state
  const [session, setSession] = useState(null)
  const [sessionLoading, setSessionLoading] = useState(false)
  const [prompt, setPrompt] = useState('')
  const [busyAction, setBusyAction] = useState(null) // null | 'send' | 'verify' | 'draft' | 'publish' | 'delete'
  const [activeTab, setActiveTab] = useState('lesson')
  const [mobilePane, setMobilePane] = useState('chat') // 'chat' | 'preview'
  const [updatedSections, setUpdatedSections] = useState([])
  const [hasUnseenPreview, setHasUnseenPreview] = useState(false)
  const [notice, setNotice] = useState(null) // { text, lessonId?, published? }
  const [error, setError] = useState('')

  const chatEndRef = useRef(null)

  // Load learning paths for the context selector.
  useEffect(() => {
    let cancelled = false
    setPathsLoading(true)

    listInstructorPaths()
      .then((data) => {
        if (cancelled) return
        const list = Array.isArray(data?.paths) ? data.paths : []
        setPaths(list)
        if (list.length > 0) {
          const ownPath =
            user?.role === 'admin'
              ? list[0]
              : list.find((p) => Number(p.created_by) === Number(user?.id)) || list[0]
          setSelectedPathId(String(ownPath.id))
          if (DIFFICULTY_OPTIONS.includes(ownPath.difficulty_level)) {
            setDifficultyLevel(ownPath.difficulty_level)
          }
        }
      })
      .catch((err) => {
        if (!cancelled) setError(err.message || 'Could not load learning paths.')
      })
      .finally(() => {
        if (!cancelled) setPathsLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [user?.id, user?.role])

  // Load saved composer sessions whenever returning to /instructor/composer.
  useEffect(() => {
    if (sessionId) return
    let cancelled = false
    setSessionsLoading(true)

    listComposerSessions()
      .then((data) => {
        if (!cancelled) {
          setSessions(Array.isArray(data?.sessions) ? data.sessions : [])
        }
      })
      .catch(() => {
        if (!cancelled) setSessions([])
      })
      .finally(() => {
        if (!cancelled) setSessionsLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [sessionId])

  // Load existing lessons for the chosen path (optional revise mode).
  useEffect(() => {
    if (!selectedPathId) {
      setPathLessons([])
      setSelectedLessonId('')
      return
    }

    let cancelled = false
    setLessonsLoading(true)
    setSelectedLessonId('')

    listInstructorPathLessons(selectedPathId)
      .then((data) => {
        if (cancelled) return
        setPathLessons(Array.isArray(data?.lessons) ? data.lessons : [])
      })
      .catch(() => {
        if (!cancelled) setPathLessons([])
      })
      .finally(() => {
        if (!cancelled) setLessonsLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [selectedPathId])

  // Load an existing session when navigating to /instructor/composer/:sessionId.
  useEffect(() => {
    if (!sessionId) {
      setSession(null)
      setUpdatedSections([])
      setHasUnseenPreview(false)
      setActiveTab('lesson')
      setMobilePane('chat')
      setNotice(null)
      return
    }

    let cancelled = false
    setSessionLoading(true)
    setError('')
    setNotice(null)

    getComposerSession(sessionId)
      .then((data) => {
        if (cancelled) return
        const loaded = data?.session || null
        setSession(loaded)
        setUpdatedSections([])
        setHasUnseenPreview(false)
        setActiveTab(defaultTabForDraft(loaded?.draft))
        setMobilePane('chat')
      })
      .catch((err) => {
        if (!cancelled) {
          setSession(null)
          setError(err.message || 'Could not load composer session.')
        }
      })
      .finally(() => {
        if (!cancelled) setSessionLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [sessionId])

  // Keep latest chat reply visible.
  useEffect(() => {
    chatEndRef.current?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
  }, [session?.messages?.length, busyAction])

  const readiness = useMemo(() => evaluatePublishReadiness(session), [session])
  const isBusy = busyAction !== null
  const activeLessonId = session?.committed_lesson_id || session?.target_lesson_id || null

  function handlePathChange(event) {
    const nextId = event.target.value
    setSelectedPathId(nextId)
    const chosen = paths.find((p) => String(p.id) === nextId)
    if (chosen && DIFFICULTY_OPTIONS.includes(chosen.difficulty_level)) {
      setDifficultyLevel(chosen.difficulty_level)
    }
  }

  async function handleStartSession(event) {
    event.preventDefault()
    if (!selectedPathId || creating || !isOnline) return

    setCreating(true)
    setError('')

    try {
      const payload = {
        path_id: Number(selectedPathId),
        difficulty_level: difficultyLevel,
      }
      if (selectedLessonId) {
        payload.target_lesson_id = Number(selectedLessonId)
      }
      const data = await createComposerSession(payload)
      const created = data?.session
      if (created?.id) {
        navigate(`/instructor/composer/${created.id}`)
      }
    } catch (err) {
      setError(err.message || 'Could not start composer session.')
    } finally {
      setCreating(false)
    }
  }

  async function handleDeleteSession(idToDelete, titleLabel) {
    if (!isOnline || isBusy) return
    if (!window.confirm(`Delete composer session "${titleLabel}"? This removes the chat draft only (not any already-committed lesson).`)) {
      return
    }

    setBusyAction('delete')
    setError('')

    try {
      await deleteComposerSession(idToDelete)
      if (session && Number(session.id) === Number(idToDelete)) {
        navigate('/instructor/composer', { replace: true })
      } else {
        setSessions((prev) => prev.filter((s) => Number(s.id) !== Number(idToDelete)))
      }
    } catch (err) {
      setError(err.message || 'Could not delete composer session.')
    } finally {
      setBusyAction(null)
    }
  }

  async function sendText(text) {
    const trimmed = text.trim()
    if (!session?.id || !trimmed || isBusy || !isOnline) return

    setBusyAction('send')
    setError('')
    setNotice(null)

    try {
      const data = await sendComposerMessage(session.id, trimmed)
      if (data?.session) {
        setSession(data.session)
      }
      const sections = Array.isArray(data?.updated_sections) ? data.updated_sections : []
      setUpdatedSections(sections)
      const nextTab = firstTabForSections(sections)
      if (nextTab) {
        setActiveTab(nextTab)
        if (mobilePane === 'chat') {
          setHasUnseenPreview(true)
        }
      }
      setPrompt('')
    } catch (err) {
      setError(err.message || 'The AI Composer could not process that message.')
    } finally {
      setBusyAction(null)
    }
  }

  async function handleVerify() {
    if (!session?.id || isBusy || !isOnline) return

    setBusyAction('verify')
    setError('')
    setNotice(null)

    try {
      const data = await verifyComposerSession(session.id)
      if (data?.session) {
        setSession(data.session)
      }
      const v = data?.verification || {}
      const sections = v.auto_repaired ? ['exercise', 'test_cases'] : ['test_cases']
      setUpdatedSections(sections)
      setActiveTab('tests')
      setMobilePane('preview')
      setHasUnseenPreview(false)

      if (v.compile_output) {
        setError(
          v.repair_attempted
            ? 'Compilation still failed after one automatic repair attempt. Review the compiler output in Tests & Verify.'
            : 'The reference solution failed to compile. Review the compiler output in Tests & Verify.'
        )
      } else {
        const repairNote = v.auto_repaired ? ' Auto-repaired a compile error first.' : ''
        const discardNote =
          v.discarded_count > 0 ? ` ${v.discarded_count} failing input(s) discarded.` : ''
        setNotice({
          text: `Judge0 computed outputs for ${v.verified_count ?? 0} test case(s).${repairNote}${discardNote}`,
        })
      }
    } catch (err) {
      setError(err.message || 'Sandbox verification failed.')
    } finally {
      setBusyAction(null)
    }
  }

  async function handleCommit(publish) {
    if (!session?.id || isBusy || !isOnline) return

    setBusyAction(publish ? 'publish' : 'draft')
    setError('')
    setNotice(null)

    try {
      const data = await commitComposerSession(session.id, publish)
      if (data?.session) {
        setSession(data.session)
      }
      const lessonId = data?.committed?.lesson_id || null
      const actionWord = data?.action === 'updated' ? 'Updated' : 'Saved'
      setUpdatedSections([])
      setNotice({
        text: publish
          ? `Published lesson bundle${lessonId ? ` (#${lessonId})` : ''} to ${session.path_title}.`
          : `${actionWord} draft lesson bundle${lessonId ? ` (#${lessonId})` : ''} in ${session.path_title}.`,
        lessonId,
        published: Boolean(data?.published),
      })
    } catch (err) {
      setError(err.message || 'Could not save the composer bundle.')
    } finally {
      setBusyAction(null)
    }
  }

  function handleSubmitPrompt(event) {
    event.preventDefault()
    sendText(prompt)
  }

  function handleKeyDown(event) {
    if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
      event.preventDefault()
      sendText(prompt)
    }
  }

  if (pathsLoading || sessionLoading) {
    return <PageSpinner />
  }

  const messages = Array.isArray(session?.messages) ? session.messages : []

  return (
    <>
      <header className="page-head">
        <div>
          <p className="tech-label mb-1">INSTRUCTOR // AI CURRICULUM COMPOSER</p>
          <h1>{session ? session.title : 'AI Curriculum Composer'}</h1>
        </div>
        <div className="d-flex flex-wrap gap-2">
          {session && (
            <>
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                onClick={() => navigate('/instructor/composer')}
                disabled={isBusy}
              >
                All sessions
              </button>
              <button
                type="button"
                className="btn btn-outline-secondary btn-sm"
                onClick={() => handleDeleteSession(session.id, session.title)}
                disabled={!isOnline || isBusy}
              >
                Delete session
              </button>
            </>
          )}
          <Link className="btn btn-outline-secondary btn-sm" to="/instructor/paths">
            Paths &amp; Lessons
          </Link>
        </div>
      </header>

      {!isOnline && (
        <div className="alert alert-info" role="status">
          You&apos;re offline. AI composing, Judge0 verification and publishing need a network
          connection.
        </div>
      )}

      {error && (
        <div className="alert alert-danger" role="alert">
          {error}
        </div>
      )}

      {notice && (
        <div className="composer-notice" role="status" aria-live="polite">
          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <strong>{notice.text}</strong>
            {notice.lessonId && (
              <div className="d-flex flex-wrap gap-2">
                {notice.published && (
                  <Link className="btn btn-primary btn-sm" to={`/lessons/${notice.lessonId}`}>
                    Open Learner View
                  </Link>
                )}
                <Link
                  className="btn btn-outline-primary btn-sm"
                  to={`/instructor/lessons/${notice.lessonId}/edit`}
                >
                  Edit Lesson
                </Link>
              </div>
            )}
          </div>
        </div>
      )}

      {!session ? (
        <>
          <section className="composer-context" aria-label="Session context">
            <p className="tech-label mb-2" style={{ color: 'var(--lime)' }}>
              STEP 01 // CHOOSE COURSE, PATH &amp; LEVEL
            </p>

            {paths.length === 0 ? (
              <div className="alert alert-info mb-0">
                No learning paths found yet. Create a path under{' '}
                <Link to="/instructor/paths">Paths &amp; Lessons</Link> first.
              </div>
            ) : (
              <form onSubmit={handleStartSession} className="row g-3 align-items-end">
                <div className="col-12 col-lg-5">
                  <label className="form-label" htmlFor="composer-path">
                    Path &amp; Language
                  </label>
                  <select
                    id="composer-path"
                    className="form-select"
                    value={selectedPathId}
                    onChange={handlePathChange}
                  >
                    {paths.map((p) => {
                      const readOnly =
                        user?.role !== 'admin' &&
                        p.created_by !== undefined &&
                        Number(p.created_by) !== Number(user?.id)
                      const meta = [p.language_name, p.difficulty_level].filter(Boolean).join(' · ')
                      return (
                        <option key={p.id} value={p.id}>
                          {p.title}
                          {meta ? ` (${meta})` : ''}
                          {readOnly ? ' — view only' : ''}
                        </option>
                      )
                    })}
                  </select>
                </div>

                <div className="col-12 col-sm-6 col-lg-3">
                  <label className="form-label" htmlFor="composer-level">
                    Difficulty Level
                  </label>
                  <select
                    id="composer-level"
                    className="form-select"
                    value={difficultyLevel}
                    onChange={(e) => setDifficultyLevel(e.target.value)}
                  >
                    {DIFFICULTY_OPTIONS.map((lvl) => (
                      <option key={lvl} value={lvl}>
                        {lvl.charAt(0).toUpperCase() + lvl.slice(1)}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="col-12 col-sm-6 col-lg-4">
                  <label className="form-label" htmlFor="composer-lesson">
                    Lesson Scope (optional)
                  </label>
                  <select
                    id="composer-lesson"
                    className="form-select"
                    value={selectedLessonId}
                    onChange={(e) => setSelectedLessonId(e.target.value)}
                    disabled={lessonsLoading}
                  >
                    <option value="">Create a new lesson bundle</option>
                    {pathLessons.map((lesson) => (
                      <option key={lesson.id} value={lesson.id}>
                        Revise: {lesson.title}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="col-12 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1">
                  <p className="small mb-0" style={{ color: 'var(--offwhite)', opacity: 0.85 }}>
                    Drafts stay isolated inside your session until verified in Judge0 and committed.
                  </p>
                  <button
                    type="submit"
                    className="btn btn-primary"
                    disabled={!isOnline || creating || !selectedPathId}
                  >
                    {creating ? 'Starting…' : 'Open Composer Workspace →'}
                  </button>
                </div>
              </form>
            )}
          </section>

          <section className="composer-sessions" aria-label="Saved composer sessions">
            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
              <div>
                <p className="tech-label mb-1">RESUME DRAFTING</p>
                <h2 className="h5 mb-0">Saved Sessions ({sessions.length})</h2>
              </div>
            </div>

            {sessionsLoading ? (
              <PageSpinner />
            ) : sessions.length === 0 ? (
              <div className="composer-empty-preview">
                <p className="fw-bold mb-1">No saved composer sessions yet</p>
                <p className="small text-secondary mb-0">
                  Start a session above to draft your first AI-composed lesson bundle.
                </p>
              </div>
            ) : (
              <div className="composer-session-grid">
                {sessions.map((s) => (
                  <article key={s.id} className="composer-session-card">
                    <div>
                      <div className="d-flex flex-wrap align-items-center gap-2">
                        <span className="tag tag--lime">{s.language_name}</span>
                        <span className="tag">{s.difficulty_level}</span>
                        <span className={`tag ${s.status === 'committed' ? 'tag--dark' : ''}`}>
                          {s.status === 'committed' ? 'COMMITTED' : 'DRAFTING'}
                        </span>
                      </div>
                      <h3 className="composer-session-card__title">{s.title}</h3>
                      <p className="small text-secondary mb-0">
                        {s.path_title}
                        {user?.role === 'admin' && s.author_name ? ` · ${s.author_name}` : ''}
                      </p>
                      {s.updated_at && (
                        <p className="tech-label mt-2 mb-0">
                          UPDATED {formatUpdated(s.updated_at)}
                        </p>
                      )}
                    </div>

                    <div className="d-flex flex-wrap gap-2">
                      <Link
                        className="btn btn-primary btn-sm flex-fill"
                        to={`/instructor/composer/${s.id}`}
                      >
                        Resume
                      </Link>
                      {s.committed_lesson_id && (
                        <Link
                          className="btn btn-outline-primary btn-sm"
                          to={`/instructor/lessons/${s.committed_lesson_id}/edit`}
                        >
                          Edit
                        </Link>
                      )}
                      <button
                        type="button"
                        className="btn btn-outline-secondary btn-sm"
                        disabled={!isOnline || isBusy}
                        onClick={() => handleDeleteSession(s.id, s.title)}
                      >
                        Delete
                      </button>
                    </div>
                  </article>
                ))}
              </div>
            )}
          </section>
        </>
      ) : (
        <>
          <section className="composer-context d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div className="d-flex flex-wrap align-items-center gap-2">
              <span className="tag tag--lime">{session.language_name}</span>
              <span className="tag">{session.difficulty_level}</span>
              <span className="tag">{session.path_title}</span>
              {activeLessonId && <span className="tag tag--dark">LESSON #{activeLessonId}</span>}
            </div>
            <span className="tech-label mb-0" style={{ color: 'var(--offwhite)' }}>
              {session.status === 'committed' ? 'COMMITTED TO PATH' : 'DRAFTING IN SESSION'}
            </span>
          </section>

          <section className="composer-action-bar" aria-label="Verification and publishing actions">
            <div className="d-flex flex-column gap-1">
              <div className="composer-readiness">
                <span className={`tag ${session.draft?.lesson ? 'tag--lime' : ''}`}>
                  Lesson {session.draft?.lesson ? '✓' : '—'}
                </span>
                <span className={`tag ${session.draft?.quiz?.questions?.length ? 'tag--lime' : ''}`}>
                  Quiz {session.draft?.quiz ? `(${session.draft.quiz.questions?.length || 0})` : '—'}
                </span>
                <span className={`tag ${session.draft?.exercise ? 'tag--lime' : ''}`}>
                  Exercise {session.draft?.exercise ? '✓' : '—'}
                </span>
                {session.draft?.exercise && (
                  <span className={`tag ${readiness.canPublish ? 'tag--lime' : ''}`}>
                    Judge0 {readiness.canPublish ? '✓' : 'Pending'}
                  </span>
                )}
              </div>
              {readiness.blockers.length > 0 && (
                <p className="small text-secondary mb-0">
                  To publish: {readiness.blockers[0]}.
                </p>
              )}
            </div>

            <div className="composer-action-bar__buttons d-flex flex-wrap gap-2">
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                disabled={!isOnline || isBusy || !readiness.canVerify}
                onClick={handleVerify}
              >
                {busyAction === 'verify' ? 'Verifying in Judge0…' : 'Verify in Sandbox'}
              </button>
              <button
                type="button"
                className="btn btn-outline-secondary btn-sm"
                disabled={!isOnline || isBusy || !readiness.canSaveDraft}
                onClick={() => handleCommit(false)}
              >
                {busyAction === 'draft' ? 'Saving…' : 'Save Draft'}
              </button>
              <button
                type="button"
                className="btn btn-primary btn-sm"
                disabled={!isOnline || isBusy || !readiness.canPublish}
                onClick={() => handleCommit(true)}
              >
                {busyAction === 'publish' ? 'Publishing…' : 'Save & Publish'}
              </button>
            </div>
          </section>

          <div className="seg d-lg-none mb-3" role="group" aria-label="Composer view">
            <button
              type="button"
              aria-pressed={mobilePane === 'chat'}
              onClick={() => setMobilePane('chat')}
            >
              Chat
            </button>
            <button
              type="button"
              aria-pressed={mobilePane === 'preview'}
              onClick={() => {
                setMobilePane('preview')
                setHasUnseenPreview(false)
              }}
            >
              Preview{hasUnseenPreview ? ' •' : ''}
            </button>
          </div>

          <div className="composer-workspace">
            <section
              className={`composer-pane${mobilePane === 'preview' ? ' composer-pane--hidden-mobile' : ''}`}
              aria-label="Composer chat"
            >
              <div className="composer-pane__head">
                <span className="tech-label mb-0" style={{ color: 'var(--lime)' }}>
                  CHAT // SESSION #{session.id}
                </span>
                <span className="tech-label mb-0" style={{ color: 'var(--offwhite)' }}>
                  {messages.length} MSG{messages.length === 1 ? '' : 'S'}
                </span>
              </div>

              <div className="composer-chat-log" aria-live="polite">
                {messages.length === 0 ? (
                  <div className="composer-empty-chat">
                    <p className="fw-bold mb-1">Describe what you want to teach</p>
                    <p className="small text-secondary mb-0">
                      Example: &ldquo;Create a {session.difficulty_level} {session.language_name}{' '}
                      lesson on conditionals with 3 quiz questions, 1 coding exercise, and 4 test
                      inputs.&rdquo;
                    </p>
                  </div>
                ) : (
                  messages.map((msg) => {
                    const isUser = msg.role === 'user'
                    const sections = Array.isArray(msg.updated_sections)
                      ? msg.updated_sections
                      : []
                    const warnings = Array.isArray(msg.warnings) ? msg.warnings : []

                    return (
                      <div
                        key={msg.id}
                        className={`composer-msg ${
                          isUser ? 'composer-msg--user' : 'composer-msg--assistant'
                        }`}
                      >
                        <div className="composer-msg__meta">
                          <strong>{isUser ? 'Instructor' : 'AI Composer'}</strong>
                          {!isUser && msg.model && <span>{msg.model}</span>}
                          {!isUser && msg.auto_repaired && (
                            <span className="tag tag--lime">AUTO-REPAIRED</span>
                          )}
                        </div>
                        <p className="mb-0" style={{ whiteSpace: 'pre-wrap' }}>
                          {msg.text}
                        </p>
                        {sections.length > 0 && (
                          <div className="d-flex flex-wrap gap-1 mt-2">
                            {sections.map((sec) => (
                              <span key={sec} className="tag tag--dark">
                                {sec}
                              </span>
                            ))}
                          </div>
                        )}
                        {warnings.length > 0 && (
                          <ul className="composer-msg__warnings">
                            {warnings.map((w, i) => (
                              <li key={i}>{w}</li>
                            ))}
                          </ul>
                        )}
                      </div>
                    )
                  })
                )}
                {busyAction === 'send' && (
                  <div className="composer-msg composer-msg--assistant">
                    <div className="composer-msg__meta">
                      <strong>AI Composer</strong>
                    </div>
                    <p className="mb-0 small">Patching draft…</p>
                  </div>
                )}
                <div ref={chatEndRef} />
              </div>

              <div className="composer-chips" role="group" aria-label="Quick actions">
                {QUICK_PROMPTS.map((chip) => (
                  <button
                    key={chip.label}
                    type="button"
                    className="composer-chip"
                    disabled={!isOnline || isBusy}
                    onClick={() => sendText(chip.text)}
                  >
                    + {chip.label}
                  </button>
                ))}
              </div>

              <form onSubmit={handleSubmitPrompt} className="composer-input-area">
                <label className="visually-hidden" htmlFor="composer-prompt">
                  Instruction for the AI Composer
                </label>
                <textarea
                  id="composer-prompt"
                  className="form-control mb-2"
                  placeholder={`Ask the AI to create or revise this ${session.language_name} bundle… (Ctrl+Enter to send)`}
                  value={prompt}
                  onChange={(e) => setPrompt(e.target.value)}
                  onKeyDown={handleKeyDown}
                  maxLength={2000}
                  disabled={!isOnline || isBusy}
                />
                <div className="d-flex align-items-center justify-content-between gap-2">
                  <span className="tech-label mb-0">{prompt.length} / 2000</span>
                  <button
                    type="submit"
                    className="btn btn-primary"
                    disabled={!isOnline || isBusy || prompt.trim().length < 3}
                  >
                    {busyAction === 'send' ? 'Sending…' : 'Send instruction'}
                  </button>
                </div>
              </form>
            </section>

            <ComposerPreviewPane
              session={session}
              activeTab={activeTab}
              onSelectTab={setActiveTab}
              updatedSections={updatedSections}
              onVerify={handleVerify}
              verifying={busyAction === 'verify'}
              isOnline={isOnline}
              className={mobilePane === 'chat' ? 'composer-pane--hidden-mobile' : ''}
            />
          </div>
        </>
      )}
    </>
  )
}