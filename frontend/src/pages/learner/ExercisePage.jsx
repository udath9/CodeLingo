import { useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { getExercise, runExercise, submitExercise } from '../../api/exercises.js'
import CodeEditor from '../../components/CodeEditor.jsx'
import HintPanel from '../../components/HintPanel.jsx'
import MarkdownContent from '../../components/MarkdownContent.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'
import ResultsPanel from '../../components/ResultsPanel.jsx'
import RewardModal from '../../components/RewardModal.jsx'
import { useAuth } from '../../context/AuthContext.jsx'
import { useProgress } from '../../context/ProgressContext.jsx'
import { useOnlineStatus } from '../../hooks/useOnlineStatus.js'

// Drafts survive a page refresh (but not closing the tab). Storage can fail, so every call is guarded.
function readDraft(key) {
  try {
    return sessionStorage.getItem(key)
  } catch {
    return null
  }
}
function writeDraft(key, value) {
  try {
    sessionStorage.setItem(key, value)
  } catch {
    /* ignore */
  }
}
function clearDraft(key) {
  try {
    sessionStorage.removeItem(key)
  } catch {
    /* ignore */
  }
}

export default function ExercisePage() {
  const { id } = useParams()
  const { user } = useAuth()
  const { refresh } = useProgress()
  const isOnline = useOnlineStatus()
  const draftKey = `codelingo:draft:${user.id}:${id}`

  const [attempt, setAttempt] = useState(0)
  const [load, setLoad] = useState({ status: 'loading', data: null, error: null })
  const [code, setCode] = useState('')
  const [pane, setPane] = useState('task') // which section shows on small screens
  const [busy, setBusy] = useState(null) // 'run' | 'submit' | null
  const [cooling, setCooling] = useState(false) // the server allows one run every 3 seconds
  const [view, setView] = useState(null)
  const [error, setError] = useState('')
  const [rewards, setRewards] = useState(null)
  const [passed, setPassed] = useState(false)
  const [lessonInfo, setLessonInfo] = useState(null)
  const [failedAttemptId, setFailedAttemptId] = useState(null) // the last graded submission that failed
  const resultsRef = useRef(null)
  const coolTimer = useRef(null)

  useEffect(() => () => clearTimeout(coolTimer.current), [])

  useEffect(() => {
    let cancelled = false

    setLoad({ status: 'loading', data: null, error: null })
    setView(null)
    setError('')
    setRewards(null)
    setLessonInfo(null)
    setPane('task')

    getExercise(id)
      .then((data) => {
        if (cancelled) return
        setCode(readDraft(draftKey) ?? data.my.last_code ?? data.exercise.starter_code)
        setPassed(data.my.passed)
        setLoad({ status: 'ok', data, error: null })
      })
      .catch((err) => {
        if (cancelled) return
        let status = 'error'
        if (err.code === 'lesson_locked') status = 'locked'
        else if (err.status === 404) status = 'notfound'
        setLoad({ status, data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [id, attempt, draftKey])

  // Bring the results into view after every run.
  useEffect(() => {
    if (view && resultsRef.current) resultsRef.current.scrollIntoView({ block: 'nearest' })
  }, [view])

  if (load.status === 'loading') return <PageSpinner />

  if (load.status === 'locked') {
    return (
      <div className="text-center py-5">
        <h1 className="display-6">🔒 This exercise is locked</h1>
        <p className="text-secondary">Finish the previous lesson to unlock it.</p>
        <Link className="btn btn-primary" to="/learn">
          Back to the path
        </Link>
      </div>
    )
  }

  if (load.status === 'notfound') {
    return (
      <div className="text-center py-5">
        <h1 className="display-6">Exercise not found</h1>
        <Link className="btn btn-primary" to="/learn">
          Back to the path
        </Link>
      </div>
    )
  }

  if (load.status === 'error') {
    return (
      <div className="panel">
        <div className="alert alert-danger" role="alert">
          {!isOnline
            ? 'Coding exercises require an internet connection to load, run Java code and request AI hints.'
            : `Could not load the exercise: ${load.error}`}
        </div>
        <div className="d-flex flex-wrap gap-2">
          <button
            type="button"
            className="btn btn-primary"
            disabled={!isOnline}
            onClick={() => setAttempt((n) => n + 1)}
          >
            Try again
          </button>
          <Link className="btn btn-outline-primary" to="/learn">
            Back to the path
          </Link>
        </div>
      </div>
    )
  }

  const { exercise, lesson, visible_tests: visibleTests, hidden_count: hiddenCount } = load.data
  const totalTests = visibleTests.length + hiddenCount

  function handleChange(value) {
    setCode(value)
    writeDraft(draftKey, value)
  }

  function handleReset() {
    if (
      code !== exercise.starter_code &&
      !window.confirm('Reset your code to the starting code? Your changes will be lost.')
    ) {
      return
    }
    setCode(exercise.starter_code)
    clearDraft(draftKey)
  }

  async function execute(kind) {
    if (!isOnline || busy || cooling) return

    setBusy(kind)
    setError('')
    setPane('results')

    try {
      if (kind === 'run') {
        const data = await runExercise(id, code)
        setView({
          kind,
          passed: data.passed,
          testsPassed: data.tests_passed,
          testsTotal: data.tests_total,
          compileError: data.compile_error,
          results: data.results,
        })
      } else {
        const data = await submitExercise(id, code)
        const didPass = data.attempt.status === 'passed'
        setView({
          kind,
          passed: didPass,
          testsPassed: data.attempt.tests_passed,
          testsTotal: data.attempt.tests_total,
          compileError: data.compile_error,
          results: data.results,
        })
        setFailedAttemptId(didPass ? null : data.attempt.id)
        if (didPass) {
          setPassed(true)
          setLessonInfo(data.lesson)
        }
        if (data.rewards) setRewards(data.rewards)
        refresh()
      }
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(null)
      setCooling(true)
      clearTimeout(coolTimer.current)
      coolTimer.current = setTimeout(() => setCooling(false), 3100)
    }
  }

  const paneClass = (name) => `ex-pane${pane === name ? ' is-active' : ''}`

  return (
    <>
      <RewardModal rewards={rewards} onClose={() => setRewards(null)} />

      <Link to={`/lessons/${lesson.id}`} className="btn btn-link px-0">
        ← Back to the lesson
      </Link>

      <header className="page-head">
        <div>
          <p className="tech-label mb-1">EXERCISE // {lesson.title.toUpperCase()}</p>
          <h1>{exercise.title}</h1>
        </div>
        <div className="d-flex flex-wrap gap-2">
          <span className="tag">{exercise.difficulty}</span>
          <span className="tag tag--lime">+{exercise.xp_reward} XP</span>
          {passed && <span className="tag tag--dark">PASSED ✔</span>}
        </div>
      </header>

      {!isOnline && (
        <div className="alert alert-info" role="status">
          You&apos;re offline. You can keep editing your Java draft (saved automatically in this
          tab), then reconnect to Run, Submit or request AI hints.
        </div>
      )}

      <div className="seg d-lg-none mb-3" role="group" aria-label="Exercise sections">
        <button type="button" aria-pressed={pane === 'task'} onClick={() => setPane('task')}>
          Task
        </button>
        <button type="button" aria-pressed={pane === 'code'} onClick={() => setPane('code')}>
          Code
        </button>
        <button type="button" aria-pressed={pane === 'results'} onClick={() => setPane('results')}>
          Results
        </button>
      </div>

      <div className="ex-layout">
        <section className={`${paneClass('task')} ex-task panel`} aria-label="Task">
          <MarkdownContent>{exercise.instructions_md}</MarkdownContent>
          <p className="tech-label mt-3 mb-0">
            {visibleTests.length} EXAMPLE TEST{visibleTests.length === 1 ? '' : 'S'} (RUN) ·{' '}
            {hiddenCount} HIDDEN (SUBMIT) · {totalTests} IN TOTAL
          </p>
        </section>

        <div className="ex-right">
          <section className={paneClass('code')} aria-label="Code">
            <CodeEditor value={code} onChange={handleChange} readOnly={Boolean(busy)} />

            <div className="ex-actions">
              <button
                type="button"
                className="btn btn-outline-primary"
                disabled={!isOnline || Boolean(busy) || cooling}
                onClick={() => execute('run')}
              >
                {busy === 'run' ? 'Running…' : 'Run'}
              </button>
              <button
                type="button"
                className="btn btn-primary"
                disabled={!isOnline || Boolean(busy) || cooling}
                onClick={() => execute('submit')}
              >
                {busy === 'submit' ? 'Grading…' : 'Submit'}
              </button>
              <button
                type="button"
                className="btn btn-outline-secondary btn-sm"
                disabled={Boolean(busy)}
                onClick={handleReset}
              >
                Reset
              </button>
              <button
                type="button"
                className="btn btn-outline-secondary btn-sm"
                onClick={() => {
                  setPane('results')
                  setTimeout(
                    () => document.getElementById('hint-heading')?.scrollIntoView({ block: 'center' }),
                    50
                  )
                }}
              >
                Hints
              </button>
            </div>
            <p className="tech-label mt-3 mb-0">
              RUN CHECKS THE EXAMPLES ONLY. SUBMIT GRADES EVERYTHING. KEYBOARD: PRESS ESC, THEN TAB,
              TO LEAVE THE EDITOR.
            </p>
          </section>

          <section ref={resultsRef} className={paneClass('results')} aria-label="Results">
            {error && (
              <div className="alert alert-danger" role="alert">
                {error}
              </div>
            )}

            <ResultsPanel view={view} busy={busy} />

            <div className="mt-3">
              <HintPanel
                exerciseId={exercise.id}
                attemptId={failedAttemptId}
                xpReward={exercise.xp_reward}
                passed={passed}
              />
            </div>

            {passed && view?.kind === 'submit' && view.passed && lessonInfo && (
              <div className="panel mt-3">
                <p className="tech-label mb-1">NEXT STEP</p>
                {lessonInfo.completed ? (
                  <>
                    <p className="fw-semibold">🎉 Lesson complete!</p>
                    {lessonInfo.next_lesson_id ? (
                      <Link
                        className="btn btn-success btn-lg"
                        to={`/lessons/${lessonInfo.next_lesson_id}`}
                      >
                        Next lesson →
                      </Link>
                    ) : (
                      <Link className="btn btn-success btn-lg" to="/learn">
                        You finished the path! Back to the map
                      </Link>
                    )}
                  </>
                ) : (
                  <>
                    <p>
                      Exercise done. Finish the rest of the lesson (the quiz and any other
                      exercises) to complete it.
                    </p>
                    <Link className="btn btn-primary" to={`/lessons/${lesson.id}`}>
                      Back to the lesson
                    </Link>
                  </>
                )}
              </div>
            )}
          </section>
        </div>
      </div>
    </>
  )
}