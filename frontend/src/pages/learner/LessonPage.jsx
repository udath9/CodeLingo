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
  const { refresh } = useProgress()
  const [attempt, setAttempt] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: null })
  const [completing, setCompleting] = useState(false)
  const [completeError, setCompleteError] = useState('')
  const [justCompleted, setJustCompleted] = useState(false)
  const [rewards, setRewards] = useState(null)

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

  const backTo = state.data?.lesson?.path_id
    ? `/learn?path=${state.data.lesson.path_id}`
    : '/learn'

  const backLink = (
    <Link to={backTo} className="btn btn-link px-0">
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

  const { lesson, has_quiz: hasQuiz, quiz_id: quizId } = state.data
  const exercises = state.data.exercises ?? []
  const prevLessonId = state.data.prev_lesson_id
  const nextLessonId = state.data.next_lesson_id
  const isDone = lesson.status === 'completed'
  const hasPractice = hasQuiz || exercises.length > 0

  return (
    <>
      <RewardModal rewards={rewards} onClose={() => setRewards(null)} />

      {backLink}
      <h1 className="h3 mb-4">{lesson.title}</h1>

      <MarkdownContent>{lesson.content_md}</MarkdownContent>

      <hr className="my-4" />

      {completeError && (
        <div className="alert alert-danger" role="alert">
          {completeError}
        </div>
      )}

      {isDone && (
        <div className={`card border-success mb-4 ${justCompleted ? 'celebrate' : ''}`} aria-live="polite">
          <div className="card-body text-center">
            <p className="h4 mb-1">{justCompleted ? '🎉 Lesson complete!' : '✔ You completed this lesson'}</p>
            {justCompleted && <p className="text-secondary mb-3">Nice work. Keep the momentum going.</p>}
            {nextLessonId ? (
              <Link className="btn btn-success btn-lg mt-2" to={`/lessons/${nextLessonId}`}>
                Next lesson →
              </Link>
            ) : (
              <Link className="btn btn-success btn-lg mt-2" to={backTo}>
                You finished the path! Back to the map
              </Link>
            )}
          </div>
        </div>
      )}

      {hasPractice && (
        <section className="panel" aria-labelledby="practice-heading">
          <p className="tech-label mb-1">{isDone ? 'PRACTICE // REPLAY ANY TIME' : 'PRACTICE // REQUIRED TO COMPLETE'}</p>
          <h2 id="practice-heading" className="h4">
            Quiz and exercises
          </h2>
          {!isDone && (
            <p className="text-secondary">
              Pass the quiz{exercises.length > 0 ? ' and every coding exercise' : ''} to complete this lesson. You can try again as often as you like.
            </p>
          )}

          <ul className="history">
            {hasQuiz && quizId && (
              <li>
                <span className="grow">Quiz</span>
                <Link className="btn btn-primary btn-sm" to={`/quizzes/${quizId}`}>
                  {isDone ? 'Retake' : 'Take the quiz'}
                </Link>
              </li>
            )}
            {exercises.map((exercise) => (
              <li key={exercise.id}>
                <span className="grow">{exercise.title}</span>
                <span className="tag">{exercise.difficulty}</span>
                <span className="tech-label">+{exercise.xp_reward} XP</span>
                <span className={`tag ${exercise.passed ? 'tag--lime' : ''}`}>{exercise.passed ? 'PASSED' : 'TO DO'}</span>
                <Link className="btn btn-outline-primary btn-sm" to={`/exercises/${exercise.id}`}>
                  {exercise.passed ? 'Open' : 'Start'}
                </Link>
              </li>
            ))}
          </ul>
        </section>
      )}

      {!isDone && !hasPractice && (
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