import { Link } from 'react-router-dom'
import MarkdownContent from '../MarkdownContent.jsx'

const TABS = [
  { id: 'lesson', label: 'Lesson', sectionKey: 'lesson' },
  { id: 'quiz', label: 'Quiz', sectionKey: 'quiz' },
  { id: 'exercise', label: 'Exercise', sectionKey: 'exercise' },
  { id: 'tests', label: 'Tests & Verify', sectionKey: 'test_cases' },
]

function displayIo(value) {
  if (value === null || value === undefined) return '(pending Judge0 verification)'
  if (value === '') return '(empty)'
  return value
}

function QuestionTypeBadge({ type }) {
  const labels = {
    mcq_single: 'Single choice',
    mcq_multi: 'Multi select',
    fill_blank: 'Fill in blank',
    output_prediction: 'Output prediction',
  }
  return <span className="tag">{labels[type] || type}</span>
}

function ManualEditLink({ to, label, fallbackText }) {
  if (!to) {
    return fallbackText ? <span className="tech-label mb-0">{fallbackText}</span> : null
  }
  return (
    <Link to={to} className="btn btn-outline-primary btn-sm">
      {label}
    </Link>
  )
}

function LessonTab({ lesson, languageName, codeFence, manualUrl }) {
  if (!lesson) {
    return (
      <div className="composer-empty-preview">
        <p className="fw-bold mb-1">No lesson drafted yet</p>
        <p className="small text-secondary mb-3">
          Ask the composer to draft a {languageName} lesson, or click the &ldquo;Draft lesson&rdquo;
          quick chip.
        </p>
        <ManualEditLink to={manualUrl} label="Open manual lesson editor" />
      </div>
    )
  }

  return (
    <article>
      <div className="composer-section-head">
        <div>
          <p className="tech-label mb-1">
            LESSON PREVIEW // {languageName.toUpperCase()} ({codeFence})
          </p>
          <h2 className="h4 mb-0">{lesson.title}</h2>
        </div>
        <div className="d-flex flex-wrap align-items-center gap-2">
          <span className="tag tag--lime">+{lesson.xp_reward ?? 10} XP</span>
          <ManualEditLink to={manualUrl} label="Edit manually" />
        </div>
      </div>
      <div className="markdown-body">
        <MarkdownContent>{lesson.content_md}</MarkdownContent>
      </div>
    </article>
  )
}

function QuizTab({ quiz, codeFence, manualUrl }) {
  if (!quiz) {
    return (
      <div className="composer-empty-preview">
        <p className="fw-bold mb-1">No quiz drafted yet</p>
        <p className="small text-secondary mb-3">
          Ask for quiz questions to preview them with accepted answers and explanations.
        </p>
        <ManualEditLink
          to={manualUrl}
          label="Open quiz builder"
          fallbackText="Save Draft first to edit manually"
        />
      </div>
    )
  }

  const questions = Array.isArray(quiz.questions) ? quiz.questions : []
  const totalMarks = questions.reduce((sum, q) => sum + Number(q.points || 0), 0)

  return (
    <div>
      <div className="composer-section-head">
        <div>
          <p className="tech-label mb-1">QUIZ PREVIEW // {questions.length} QUESTION(S)</p>
          <h2 className="h4 mb-0">{quiz.title}</h2>
        </div>
        <div className="d-flex flex-wrap align-items-center gap-2">
          <span className="tag">Pass {quiz.pass_percent ?? 70}%</span>
          <span className="tag tag--lime">{totalMarks} pts</span>
          <ManualEditLink
            to={manualUrl}
            label="Edit manually"
            fallbackText="Save Draft to edit manually"
          />
        </div>
      </div>

      {questions.length === 0 ? (
        <p className="text-secondary small">Quiz shell created, no questions yet.</p>
      ) : (
        questions.map((q, index) => (
          <div key={`${index}-${q.type}`} className="composer-q-card">
            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
              <div className="d-flex flex-wrap align-items-center gap-2">
                <span className="tag tag--dark">Q{index + 1}</span>
                <QuestionTypeBadge type={q.type} />
              </div>
              <span className="tech-label mb-0">{q.points ?? 1} PT</span>
            </div>

            <div className="markdown-body">
              <MarkdownContent>{q.prompt_md || ''}</MarkdownContent>
            </div>

            {q.code_snippet && (
              <pre className="quiz-code mt-2 mb-2">
                <span className="tech-label d-block mb-1" style={{ color: 'var(--lime)' }}>
                  {codeFence}
                </span>
                <code>{q.code_snippet}</code>
              </pre>
            )}

            {Array.isArray(q.options) && q.options.length > 0 && (
              <ul className="composer-q-options">
                {q.options.map((opt, optIndex) => (
                  <li
                    key={optIndex}
                    className={`composer-q-option${opt.is_correct ? ' composer-q-option--correct' : ''}`}
                  >
                    <span>{opt.text}</span>
                    {opt.is_correct && <span className="tag tag--dark">CORRECT</span>}
                  </li>
                ))}
              </ul>
            )}

            {Array.isArray(q.accepted_answers) && q.accepted_answers.length > 0 && (
              <div className="mt-2">
                <p className="tech-label mb-1">
                  ACCEPTED ANSWERS {q.case_sensitive ? '(CASE-SENSITIVE)' : '(CASE-INSENSITIVE)'}
                </p>
                <div className="d-flex flex-wrap gap-2">
                  {q.accepted_answers.map((ans, ansIndex) => (
                    <code key={ansIndex} className="quiz-answer">
                      {ans}
                    </code>
                  ))}
                </div>
              </div>
            )}

            {q.explanation_md && (
              <div className="mt-2 pt-2 border-top border-dark small">
                <p className="tech-label mb-1">EXPLANATION</p>
                <div className="markdown-body">
                  <MarkdownContent>{q.explanation_md}</MarkdownContent>
                </div>
              </div>
            )}
          </div>
        ))
      )}
    </div>
  )
}

function ExerciseTab({ exercise, languageName, codeFence, manualUrl }) {
  if (!exercise) {
    return (
      <div className="composer-empty-preview">
        <p className="fw-bold mb-1">No coding exercise drafted yet</p>
        <p className="small text-secondary mb-3">
          Ask the composer to create a {languageName} coding exercise with starter code and a
          reference solution.
        </p>
        <ManualEditLink
          to={manualUrl}
          label="Open exercise builder"
          fallbackText="Save Draft first to edit manually"
        />
      </div>
    )
  }

  return (
    <div>
      <div className="composer-section-head">
        <div>
          <p className="tech-label mb-1">
            EXERCISE PREVIEW // {languageName.toUpperCase()} ({codeFence})
          </p>
          <h2 className="h4 mb-0">{exercise.title}</h2>
        </div>
        <div className="d-flex flex-wrap align-items-center gap-2">
          <span className="tag">{exercise.difficulty || 'easy'}</span>
          <span className="tag tag--lime">+{exercise.xp_reward ?? 25} XP</span>
          <ManualEditLink
            to={manualUrl}
            label="Edit manually"
            fallbackText="Save Draft to edit manually"
          />
        </div>
      </div>

      <div className="markdown-body mb-3">
        <MarkdownContent>{exercise.instructions_md || ''}</MarkdownContent>
      </div>

      <div className="d-flex flex-wrap gap-2 mb-3">
        <span className="tag">Time limit: {exercise.time_limit_ms ?? 5000} ms</span>
        <span className="tag">Memory limit: {exercise.memory_limit_kb ?? 262144} KB</span>
      </div>

      <p className="tech-label mb-1">STARTER CODE ({codeFence.toUpperCase()})</p>
      <pre className="quiz-code mb-3">
        <code>{exercise.starter_code || '(none)'}</code>
      </pre>

      <p className="tech-label mb-1">
        REFERENCE SOLUTION — INSTRUCTOR ONLY ({codeFence.toUpperCase()})
      </p>
      <pre className="quiz-code mb-0">
        <code>{exercise.reference_solution || '(not provided yet)'}</code>
      </pre>
    </div>
  )
}

function TestsTab({
  testCases,
  verification,
  manualUrl,
  canVerify,
  verifying,
  isOnline,
  onVerify,
}) {
  const cases = Array.isArray(testCases) ? testCases : []
  const discarded = Array.isArray(verification?.discarded) ? verification.discarded : []

  return (
    <div>
      <div className="composer-section-head">
        <div>
          <p className="tech-label mb-1">SANDBOX TESTS &amp; JUDGE0 STATUS</p>
          <h2 className="h5 mb-0">{cases.length} Test Case(s)</h2>
        </div>
        <div className="d-flex flex-wrap align-items-center gap-2">
          {cases.length > 0 && (
            <span className={`tag ${cases.every((t) => t.verified) ? 'tag--lime' : ''}`}>
              {cases.filter((t) => t.verified).length} / {cases.length} VERIFIED
            </span>
          )}
          {onVerify && (
            <button
              type="button"
              className="btn btn-primary btn-sm"
              disabled={!isOnline || verifying || !canVerify}
              onClick={onVerify}
            >
              {verifying ? 'Verifying…' : 'Verify in Judge0'}
            </button>
          )}
          <ManualEditLink to={manualUrl} label="Edit manually" />
        </div>
      </div>

      {verification && (
        <div
          className={`composer-verify-banner ${
            verification.passed ? 'composer-verify-banner--pass' : 'composer-verify-banner--fail'
          }`}
          role="status"
        >
          <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
            <strong>
              {verification.passed
                ? 'Judge0 Verification Passed'
                : 'Judge0 Verification Needs Attention'}
            </strong>
            <span className="tech-label mb-0">
              {verification.verified_count ?? 0} VERIFIED · {verification.discarded_count ?? 0}{' '}
              DISCARDED
            </span>
          </div>
          {verification.repair_attempted && verification.repair_summary && (
            <p className="small mb-1">
              <strong>
                {verification.auto_repaired ? 'Auto-repaired compile error:' : 'Compile check:'}
              </strong>{' '}
              {verification.repair_summary}
            </p>
          )}
          {verification.compile_output && (
            <pre className="quiz-code mt-2 mb-0">
              <code>{verification.compile_output}</code>
            </pre>
          )}
        </div>
      )}

      {cases.length === 0 ? (
        <div className="composer-empty-preview">
          <p className="fw-bold mb-1">No test inputs yet</p>
          <p className="small text-secondary mb-0">
            Expected outputs are computed by Judge0 from your reference solution—not guessed by the
            AI.
          </p>
        </div>
      ) : (
        cases.map((tc, index) => (
          <div
            key={index}
            className={`composer-test-card ${
              tc.verified ? 'composer-test-card--verified' : 'composer-test-card--pending'
            }`}
          >
            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2">
              <div className="d-flex flex-wrap align-items-center gap-2">
                <span className="tag tag--dark">#{index + 1}</span>
                <span className="tag">{tc.category || 'typical'}</span>
                <span className="tag">{tc.is_hidden ? 'Hidden' : 'Visible'}</span>
                {tc.status === 'approved' && <span className="tag tag--lime">Approved</span>}
              </div>
              <div className="d-flex flex-wrap align-items-center gap-2">
                {tc.time_ms != null && <span className="tech-label mb-0">{tc.time_ms} ms</span>}
                <span className={`tag ${tc.verified ? 'tag--lime' : ''}`}>
                  {tc.verified ? 'VERIFIED' : 'UNVERIFIED'}
                </span>
              </div>
            </div>

            {tc.reason && <p className="small text-secondary mt-2 mb-0">{tc.reason}</p>}

            <div className="composer-io-grid">
              <div>
                <p className="tech-label mb-1">STDIN</p>
                <pre className="composer-io-box">{displayIo(tc.stdin)}</pre>
              </div>
              <div>
                <p className="tech-label mb-1">EXPECTED STDOUT (JUDGE0)</p>
                <pre className="composer-io-box">
                  {tc.expected_stdout === null
                    ? '(run Judge0 to compute)'
                    : displayIo(tc.expected_stdout)}
                </pre>
              </div>
            </div>
          </div>
        ))
      )}

      {discarded.length > 0 && (
        <div className="mt-3">
          <p className="tech-label mb-2">DISCARDED BY JUDGE0 ({discarded.length})</p>
          {discarded.map((d, index) => (
            <div key={index} className="composer-test-card composer-test-card--discarded">
              <div className="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span className="tag">{d.category || 'test'}</span>
                <span className="tag tag--dark">{d.reason}</span>
              </div>
              <pre className="composer-io-box">{displayIo(d.stdin)}</pre>
              {d.stderr && <p className="small text-danger mt-1 mb-0">{d.stderr}</p>}
            </div>
          ))}
        </div>
      )}
    </div>
  )
}

export default function ComposerPreviewPane({
  session,
  activeTab,
  onSelectTab,
  updatedSections = [],
  onVerify,
  verifying = false,
  isOnline = true,
  className = '',
}) {
  const draft = session?.draft || {}
  const languageName = session?.language_name || 'Code'
  const codeFence = session?.code_fence || session?.language_slug || 'text'
  const testCases = Array.isArray(draft.test_cases) ? draft.test_cases : []
  const questionCount = Array.isArray(draft.quiz?.questions) ? draft.quiz.questions.length : 0
  const activeLessonId = session?.committed_lesson_id || session?.target_lesson_id || null
  const canVerify =
    Boolean(draft.exercise?.reference_solution?.trim()) && testCases.length > 0

  const lessonManualUrl = activeLessonId
    ? `/instructor/lessons/${activeLessonId}/edit`
    : session?.path_id
      ? `/instructor/paths/${session.path_id}/lessons/new`
      : null
  const quizManualUrl = activeLessonId ? `/instructor/lessons/${activeLessonId}/quiz` : null
  const exerciseManualUrl = activeLessonId
    ? `/instructor/lessons/${activeLessonId}/exercises`
    : null

  function countFor(tabId) {
    if (tabId === 'quiz' && draft.quiz) return questionCount
    if (tabId === 'tests' && testCases.length > 0) return testCases.length
    return null
  }

  return (
    <section
      className={`composer-pane${className ? ` ${className}` : ''}`}
      aria-label="Live draft preview"
    >
      <div className="composer-pane__head">
        <span className="tech-label mb-0" style={{ color: 'var(--lime)' }}>
          LIVE PREVIEW // {languageName.toUpperCase()} ·{' '}
          {(session?.difficulty_level || 'beginner').toUpperCase()}
        </span>
        {session?.status === 'committed' && <span className="tag tag--lime">SAVED</span>}
      </div>

      <div className="composer-tabs" role="tablist" aria-label="Bundle preview sections">
        {TABS.map((tab) => {
          const isUpdated = updatedSections.includes(tab.sectionKey)
          const count = countFor(tab.id)
          const isActive = activeTab === tab.id

          return (
            <button
              key={tab.id}
              type="button"
              role="tab"
              aria-selected={isActive}
              className={`composer-tab${isActive ? ' is-active' : ''}`}
              onClick={() => onSelectTab(tab.id)}
            >
              <span>{tab.label}</span>
              {count !== null && <span className="composer-tab__count">{count}</span>}
              {isUpdated && <span className="composer-tab__dot">UPDATED</span>}
            </button>
          )
        })}
      </div>

      <div className="composer-preview-body" role="tabpanel">
        {activeTab === 'lesson' && (
          <LessonTab
            lesson={draft.lesson}
            languageName={languageName}
            codeFence={codeFence}
            manualUrl={lessonManualUrl}
          />
        )}
        {activeTab === 'quiz' && (
          <QuizTab quiz={draft.quiz} codeFence={codeFence} manualUrl={quizManualUrl} />
        )}
        {activeTab === 'exercise' && (
          <ExerciseTab
            exercise={draft.exercise}
            languageName={languageName}
            codeFence={codeFence}
            manualUrl={exerciseManualUrl}
          />
        )}
        {activeTab === 'tests' && (
          <TestsTab
            testCases={testCases}
            verification={session?.last_verification || null}
            manualUrl={exerciseManualUrl}
            canVerify={canVerify}
            verifying={verifying}
            isOnline={isOnline}
            onVerify={onVerify}
          />
        )}
      </div>
    </section>
  )
}