import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { completeLesson, getLesson } from '../../api/learning.js'
import MarkdownContent from '../../components/MarkdownContent.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'
import RewardModal from '../../components/RewardModal.jsx'
import { useProgress } from '../../context/ProgressContext.jsx'

// Turns an API error into one of the page states.
function stateFromError(err) {
  if (err.code === 'lesson_locked') return { status: 'locked', data: null, error: err.message }
  if (err.status === 404) return { status: 'notfound', data: null, error: err.message }
  return { status: 'error', data: null, error: err.message }
}

export default function LessonPage() {
  const { id } = useParams()
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: null })
  const [completing, setCompleting] = useState(false)
  const [completeError, setCompleteError] = useState('')
  const [justCompleted, setJustCompleted] = useState(false)
  const [rewards, setRewards] = useState(null)
  const { refresh } = useProgress()

  useEffect(() => {
    let cancelled = false

    setState({ status: 'loading', data: null, error: null })
    setCompleteError('')
    setJustCompleted(false)
    window.scrollTo(0, 0)

    getLesson(id)
      .then((data) => {
        if (!cancelled) setState({ status: 'ok', data, error: null })
      })
      .catch((err) => {
        if (!cancelled) setState(stateFromError(err))
      })

    return () => {
      cancelled = true
    }
  }, [id, attempt])

  async function handleComplete() {
    setCompleting(true)
    setCompleteError('')

    try {
      const data = await completeLesson(id)
      setRewards(data.rewards)
      refresh()
      setState((current) => ({
        ...current,
        data: { ...current.data, lesson: { ...current.data.lesson, status: 'completed' } },
      }))
      setJustCompleted(true)
    } catch (err) {
      setCompleteError(err.message)
    } finally {
      setCompleting(false)
    }
  }

  const backLink = (
    <Link to="/learn" className="btn btn-link px-0">
      ← Back to the path
    </Link>
  )

  if (state.status === 'loading') return <PageSpinner />

  if (state.status === 'locked') {
    return (
      <div className="text-center py-5">
        <h1 className="display-6">🔒 This lesson is locked</h1>
        <p className="text-secondary">Finish the previous lesson to unlock it.</p>
        <Link className="btn btn-primary" to="/learn">
          Back to the path
        </Link>
      </div>
    )
  }

  if (state.status === 'notfound') {
    return (
      <div className="text-center py-5">
        <h1 className="display-6">Lesson not found</h1>
        <Link className="btn btn-primary" to="/learn">
          Back to the path
        </Link>
      </div>
    )
  }

  if (state.status === 'error') {
    return (
      <>
        {backLink}
        <div className="alert alert-danger" role="alert">
          Could not load the lesson: {state.error}
        </div>
        <button className="btn btn-primary" onClick={() => setAttempt((n) => n + 1)}>
          Try again
        </button>
      </>
    )
  }

  const { lesson, has_quiz: hasQuiz, quiz_id: quizId, exercise_count: exerciseCount } = state.data
  const prevLessonId = state.data.prev_lesson_id
  const nextLessonId = state.data.next_lesson_id
  const isDone = lesson.status === 'completed'

  return (
    <>
      {backLink}
      <RewardModal rewards={rewards} onClose={() => setRewards(null)} />
      <h1 className="h3 mb-4">{lesson.title}</h1>

      <MarkdownContent>{lesson.content_md}</MarkdownContent>

      <hr className="my-4" />

      {completeError && (
        <div className="alert alert-danger" role="alert">
          {completeError}
        </div>
      )}

      {isDone ? (
        <div className={`card border-success ${justCompleted ? 'celebrate' : ''}`} aria-live="polite">
          <div className="card-body text-center">
            <p className="h4 mb-1">{justCompleted ? '🎉 Lesson complete!' : '✔ You completed this lesson'}</p>
            {justCompleted && <p className="text-secondary mb-3">Nice work. Keep the momentum going.</p>}
            {nextLessonId ? (
              <Link className="btn btn-success btn-lg mt-2" to={`/lessons/${nextLessonId}`}>
                Next lesson →
              </Link>
            ) : (
              <Link className="btn btn-success btn-lg mt-2" to="/learn">
                You finished the path! Back to the map
              </Link>
            )}
            {hasQuiz && quizId && (
              <p className="mt-3 mb-0">
                <Link to={`/quizzes/${quizId}`}>Retake the quiz</Link>
              </p>
            )}
          </div>
        </div>
      ) : hasQuiz ? (
        <div className="card shadow-sm">
          <div className="card-body text-center">
            <p className="h5">Ready for the quiz?</p>
            <p className="text-secondary">
              Pass the quiz to complete this lesson. You can try again as often as you like.
            </p>
            <Link className="btn btn-primary btn-lg w-100" to={`/quizzes/${quizId}`}>
              Take the quiz
            </Link>
            {exerciseCount > 0 && (
              <p className="small text-secondary mt-3 mb-0">This lesson also has coding exercises to finish.</p>
            )}
          </div>
        </div>
      ) : exerciseCount > 0 ? (
        <div className="alert alert-info mb-0">
          Next up: the coding exercises for this lesson. Finish them to complete the lesson.
        </div>
      ) : (
        <button className="btn btn-primary btn-lg w-100" onClick={handleComplete} disabled={completing}>
          {completing ? 'Saving…' : 'Complete lesson'}
        </button>
      )}

      {prevLessonId && (
        <p className="mt-4 mb-0">
          <Link to={`/lessons/${prevLessonId}`}>← Previous lesson</Link>
        </p>
      )}
    </>
  )
}