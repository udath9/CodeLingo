import { Link } from 'react-router-dom'
import MarkdownContent from './MarkdownContent.jsx'

// The texts of the options with these ids, e.g. ["main()"].
function optionTexts(question, ids) {
  const list = Array.isArray(ids) ? ids : [ids]
  return list
    .map((optionId) => question.options.find((option) => option.id === optionId)?.text)
    .filter(Boolean)
}

function Answer({ children }) {
  return <code className="quiz-answer">{children}</code>
}

// What the learner answered, as text.
function yourAnswer(question, answer) {
  if (question.type === 'mcq_single' || question.type === 'mcq_multi') {
    const texts = answer === null || answer === undefined ? [] : optionTexts(question, answer)
    return texts.length > 0 ? texts.join(', ') : '(no answer)'
  }
  return typeof answer === 'string' && answer.trim() !== '' ? answer : '(no answer)'
}

// The right answer, as text (only known after the server graded the attempt).
function correctAnswer(question, result) {
  if (question.type === 'mcq_single' || question.type === 'mcq_multi') {
    return optionTexts(question, result.correct_option_ids ?? []).join(', ')
  }
  return (result.accepted_answers ?? []).join('  /  ')
}

export default function QuizResults({ quiz, result, answers, onRetry }) {
  const { attempt, results, lesson, best, pass_percent: passPercent } = result
  const passed = attempt.passed
  const byQuestion = Object.fromEntries(quiz.questions.map((question) => [question.id, question]))

  let headline = 'Keep practising 💪'
  if (attempt.perfect) headline = '💯 Perfect score!'
  else if (passed) headline = '🎉 You passed!'

  return (
    <>
      <section
        className={`card shadow-sm mb-4 ${passed ? 'border-success celebrate' : 'border-warning'}`}
        aria-live="polite"
      >
        <div className="card-body text-center">
          <p className="display-6 mb-1">{headline}</p>
          <p className="h4">
            {attempt.score} / {attempt.total} ({Math.round(attempt.percent)}%)
          </p>
          <p className="text-secondary mb-1">
            {passed ? `The pass mark is ${passPercent}%.` : `You need ${passPercent}% to pass. You can try again as often as you like.`}
          </p>
          {best && <p className="small text-secondary">Your best score: {Math.round(best.percent)}%</p>}

          <div className="d-grid gap-2 mt-3">
            {passed && lesson.completed && lesson.next_lesson_id && (
              <Link className="btn btn-success btn-lg" to={`/lessons/${lesson.next_lesson_id}`}>
                Next lesson →
              </Link>
            )}
            {passed && lesson.completed && !lesson.next_lesson_id && (
              <Link className="btn btn-success btn-lg" to="/learn">
                You finished the path! Back to the map
              </Link>
            )}
            {passed && !lesson.completed && (
              <>
                <p className="mb-1">Quiz passed! Finish the coding exercises to complete this lesson.</p>
                <Link className="btn btn-primary btn-lg" to={`/lessons/${lesson.id}`}>
                  Back to the lesson
                </Link>
              </>
            )}
            {!passed && (
              <button type="button" className="btn btn-primary btn-lg" onClick={onRetry}>
                Try again
              </button>
            )}
            {passed && (
              <button type="button" className="btn btn-outline-secondary" onClick={onRetry}>
                Retake the quiz
              </button>
            )}
            {!passed && (
              <Link className="btn btn-outline-secondary" to={`/lessons/${lesson.id}`}>
                Review the lesson
              </Link>
            )}
          </div>
        </div>
      </section>

      <h2 className="h5 mb-3">Review your answers</h2>
      <ol className="quiz-review">
        {results.map((row, index) => {
          const question = byQuestion[row.question_id]
          if (!question) return null

          return (
            <li
              key={row.question_id}
              className={`quiz-review-item ${row.is_correct ? 'quiz-review-item--right' : 'quiz-review-item--wrong'}`}
            >
              <p className="fw-semibold mb-1">
                {row.is_correct ? '✔' : '✘'} Question {index + 1}
              </p>
              <MarkdownContent>{question.prompt_md}</MarkdownContent>
              {question.code_snippet && (
                <pre className="quiz-code">
                  <code>{question.code_snippet}</code>
                </pre>
              )}
              <p className="mb-1">
                <span className="text-secondary">Your answer: </span>
                <Answer>{yourAnswer(question, answers[question.id])}</Answer>
              </p>
              {!row.is_correct && (
                <p className="mb-1">
                  <span className="text-secondary">Correct answer: </span>
                  <Answer>{correctAnswer(question, row)}</Answer>
                </p>
              )}
              {row.explanation_md && (
                <div className="small mt-2">
                  <MarkdownContent>{row.explanation_md}</MarkdownContent>
                </div>
              )}
            </li>
          )
        })}
      </ol>
    </>
  )
}