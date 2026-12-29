import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { checkAnswer, getQuiz, submitQuiz } from '../../api/quizzes.js'
import MarkdownContent from '../../components/MarkdownContent.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'
import QuestionCard, { emptyAnswer, hasAnswer } from '../../components/QuestionCard.jsx'
import QuizResults from '../../components/QuizResults.jsx'
import RewardModal from '../../components/RewardModal.jsx'
import { useProgress } from '../../context/ProgressContext.jsx'
import { useOnlineStatus } from '../../hooks/useOnlineStatus.js'
import '../../styles/quiz.css'

export default function QuizPage() {
  const { id } = useParams()
  const { refresh } = useProgress()
  const isOnline = useOnlineStatus()

  // Loading the quiz
  const [attempt, setAttempt] = useState(0)
  const [load, setLoad] = useState({ status: 'loading', data: null, error: null })

  // One run through the quiz
  const [index, setIndex] = useState(0) // which question we are on
  const [draft, setDraft] = useState(null) // the answer being typed or chosen right now
  const [answers, setAnswers] = useState({}) // question id -> answer that was checked
  const [feedback, setFeedback] = useState(null) // result of "Check" for the current question
  const [result, setResult] = useState(null) // the graded attempt after the last question
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let cancelled = false

    setLoad({ status: 'loading', data: null, error: null })

    getQuiz(id)
      .then((data) => {
        if (cancelled) return
        setIndex(0)
        setAnswers({})
        setFeedback(null)
        setResult(null)
        setError('')
        setDraft(emptyAnswer(data.questions[0].type))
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
  }, [id, attempt])

  if (load.status === 'loading') return <PageSpinner />

  if (load.status === 'locked') {
    return (
      <div className="text-center py-5">
        <h1 className="display-6">🔒 This quiz is locked</h1>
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
        <h1 className="display-6">Quiz not found</h1>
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
            ? 'Quizzes require an internet connection to load and grade answers.'
            : `Could not load the quiz: ${load.error}`}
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

  const quiz = load.data
  const questions = quiz.questions
  const total = questions.length
  const question = questions[index]
  const isLast = index === total - 1

  async function handleCheck(event) {
    event.preventDefault()
    if (!isOnline || busy || feedback || !hasAnswer(question.type, draft)) return

    setBusy(true)
    setError('')
    try {
      const data = await checkAnswer(quiz.quiz.id, question.id, draft)
      setFeedback(data)
      setAnswers((current) => ({ ...current, [question.id]: draft }))
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  function handleNext() {
    const next = index + 1
    setIndex(next)
    setFeedback(null)
    setError('')
    setDraft(emptyAnswer(questions[next].type))
    window.scrollTo(0, 0)
  }

  async function handleSubmit() {
    if (!isOnline) return
    setBusy(true)
    setError('')
    try {
      const data = await submitQuiz(quiz.quiz.id, answers)
      setResult(data)
      refresh()
      window.scrollTo(0, 0)
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  function handleRetry() {
    setIndex(0)
    setAnswers({})
    setFeedback(null)
    setResult(null)
    setError('')
    setDraft(emptyAnswer(questions[0].type))
    window.scrollTo(0, 0)
  }

  if (result) {
    return (
      <>
        <RewardModal
          key={result.attempt.id}
          rewards={result.rewards}
          onClose={() => setResult((current) => (current ? { ...current, rewards: null } : current))}
        />
        <QuizResults quiz={quiz} result={result} answers={answers} onRetry={handleRetry} />
      </>
    )
  }

  const answered = index + (feedback ? 1 : 0)
  const percent = Math.round((answered / total) * 100)

  return (
    <>
      <Link to={`/lessons/${quiz.lesson.id}`} className="btn btn-link px-0">
        ← Back to the lesson
      </Link>
      <h1 className="h4 mb-1">{quiz.quiz.title}</h1>
      <p className="text-secondary small">
        Pass mark {quiz.quiz.pass_percent}%
        {quiz.best ? ` · Your best: ${Math.round(quiz.best.percent)}%` : ''}
      </p>

      {!isOnline && (
        <div className="alert alert-info" role="status">
          You&apos;re offline. Reconnect to check answers or submit this quiz.
        </div>
      )}

      <div
        className="progress mb-1"
        role="progressbar"
        aria-label="Quiz progress"
        aria-valuenow={percent}
        aria-valuemin="0"
        aria-valuemax="100"
      >
        <div className="progress-bar" style={{ width: `${percent}%` }} />
      </div>
      <p className="small text-secondary mb-4" aria-live="polite">
        Question {index + 1} of {total}
      </p>

      <form onSubmit={handleCheck} noValidate>
        <QuestionCard
          key={question.id}
          question={question}
          value={draft}
          onChange={setDraft}
          disabled={feedback !== null || busy}
        />

        {error && (
          <div className="alert alert-danger" role="alert">
            {error}
          </div>
        )}

        {feedback && (
          <div
            className={`quiz-feedback ${feedback.is_correct ? 'quiz-feedback--right' : 'quiz-feedback--wrong'}`}
            role="status"
          >
            <p className="fw-bold mb-1">{feedback.is_correct ? '✔ Correct!' : '✘ Not quite.'}</p>
            {feedback.explanation_md && <MarkdownContent>{feedback.explanation_md}</MarkdownContent>}
          </div>
        )}

        {!feedback && (
          <button
            type="submit"
            className="btn btn-primary btn-lg w-100"
            disabled={!isOnline || busy || !hasAnswer(question.type, draft)}
          >
            {!isOnline ? 'Offline — reconnect to check' : busy ? 'Checking…' : 'Check'}
          </button>
        )}

        {feedback && !isLast && (
          <button type="button" className="btn btn-primary btn-lg w-100" onClick={handleNext}>
            Next question
          </button>
        )}

        {feedback && isLast && (
          <button
            type="button"
            className="btn btn-primary btn-lg w-100"
            onClick={handleSubmit}
            disabled={!isOnline || busy}
          >
            {!isOnline ? 'Offline — reconnect to submit' : busy ? 'Scoring…' : 'See results'}
          </button>
        )}
      </form>
    </>
  )
}