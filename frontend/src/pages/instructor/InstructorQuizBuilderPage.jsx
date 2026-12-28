import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import {
  createInstructorQuestion,
  createInstructorQuiz,
  deleteInstructorQuestion,
  deleteInstructorQuiz,
  getInstructorLessonQuiz,
  updateInstructorQuestion,
  updateInstructorQuiz,
} from '../../api/instructor.js'
import FormField from '../../components/FormField.jsx'
import MarkdownContent from '../../components/MarkdownContent.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'

const TYPE_LABELS = {
  mcq_single: 'Single choice',
  mcq_multi: 'Multiple choice',
  fill_blank: 'Fill in the blank',
  output_prediction: 'Output prediction',
}

function emptyQuestionForm() {
  return {
    type: 'mcq_single',
    prompt_md: '',
    code_snippet: '',
    points: '1',
    order_no: '',
    case_sensitive: false,
    explanation_md: '',
    options: [
      { text: '', is_correct: true },
      { text: '', is_correct: false },
      { text: '', is_correct: false },
      { text: '', is_correct: false },
    ],
    accepted_answers: [''],
  }
}

function sortQuestions(list) {
  return [...list].sort((a, b) => a.order_no - b.order_no || a.id - b.id)
}

export default function InstructorQuizBuilderPage() {
  const { lessonId } = useParams()
  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  // Quiz settings form
  const [quizForm, setQuizForm] = useState({ title: '', pass_percent: '70' })
  const [quizErrors, setQuizErrors] = useState({})
  const [quizBanner, setQuizBanner] = useState({ type: '', text: '' })
  const [savingQuiz, setSavingQuiz] = useState(false)
  const [deletingQuiz, setDeletingQuiz] = useState(false)

  // Question form (create or edit)
  const [editingQuestionId, setEditingQuestionId] = useState(null)
  const [qForm, setQForm] = useState(emptyQuestionForm)
  const [qErrors, setQErrors] = useState({})
  const [qBanner, setQBanner] = useState({ type: '', text: '' })
  const [savingQuestion, setSavingQuestion] = useState(false)
  const [deletingQuestionId, setDeletingQuestionId] = useState(null)

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading', data: null, error: '' })
    setQuizBanner({ type: '', text: '' })
    setQBanner({ type: '', text: '' })
    setEditingQuestionId(null)
    setQForm(emptyQuestionForm())

    getInstructorLessonQuiz(lessonId)
      .then((data) => {
        if (cancelled) return
        setState({ status: 'ok', data, error: '' })
        if (data.quiz) {
          setQuizForm({
            title: data.quiz.title,
            pass_percent: String(data.quiz.pass_percent),
          })
        } else {
          setQuizForm({
            title: `${data.lesson.title} Quiz`,
            pass_percent: '70',
          })
        }
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [lessonId, reloadKey])

  // ---------- Quiz settings handlers ----------

  async function handleQuizSubmit(event) {
    event.preventDefault()
    if (!state.data?.lesson.can_edit) return

    setSavingQuiz(true)
    setQuizErrors({})
    setQuizBanner({ type: '', text: '' })

    const existingQuiz = state.data.quiz
    try {
      if (!existingQuiz) {
        const res = await createInstructorQuiz({
          lesson_id: state.data.lesson.id,
          title: quizForm.title,
          pass_percent: quizForm.pass_percent,
        })
        setState((prev) => ({
          ...prev,
          data: { ...prev.data, quiz: res.quiz, questions: [] },
        }))
        setQuizBanner({ type: 'ok', text: 'Quiz created. Add your first question below.' })
      } else {
        const res = await updateInstructorQuiz(existingQuiz.id, {
          title: quizForm.title,
          pass_percent: quizForm.pass_percent,
        })
        setState((prev) => ({
          ...prev,
          data: { ...prev.data, quiz: res.quiz },
        }))
        setQuizBanner({ type: 'ok', text: 'Quiz settings saved.' })
      }
    } catch (err) {
      setQuizErrors(err.fields || {})
      if (!err.fields) setQuizBanner({ type: 'error', text: err.message })
    } finally {
      setSavingQuiz(false)
    }
  }

  async function handleDeleteQuiz() {
    const quiz = state.data?.quiz
    if (!quiz) return
    const ok = window.confirm(
      `Delete "${quiz.title}" and all ${state.data.questions.length} question(s)?`
    )
    if (!ok) return

    setDeletingQuiz(true)
    setQuizBanner({ type: '', text: '' })
    try {
      await deleteInstructorQuiz(quiz.id)
      setState((prev) => ({
        ...prev,
        data: { ...prev.data, quiz: null, questions: [] },
      }))
      setQuizForm({ title: `${state.data.lesson.title} Quiz`, pass_percent: '70' })
      setEditingQuestionId(null)
      setQForm(emptyQuestionForm())
      setQuizBanner({ type: 'ok', text: 'Quiz deleted.' })
    } catch (err) {
      setQuizBanner({ type: 'error', text: err.message })
    } finally {
      setDeletingQuiz(false)
    }
  }

  // ---------- Question form helpers ----------

  function resetQuestionForm() {
    setEditingQuestionId(null)
    setQForm(emptyQuestionForm())
    setQErrors({})
  }

  function startEditQuestion(question) {
    setEditingQuestionId(question.id)
    setQForm({
      type: question.type,
      prompt_md: question.prompt_md,
      code_snippet: question.code_snippet || '',
      points: String(question.points),
      order_no: String(question.order_no),
      case_sensitive: Boolean(question.case_sensitive),
      explanation_md: question.explanation_md || '',
      options:
        question.options && question.options.length >= 2
          ? question.options.map((o) => ({ text: o.text, is_correct: Boolean(o.is_correct) }))
          : [
              { text: '', is_correct: true },
              { text: '', is_correct: false },
            ],
      accepted_answers:
        question.accepted_answers && question.accepted_answers.length > 0
          ? [...question.accepted_answers]
          : [''],
    })
    setQErrors({})
    setQBanner({ type: '', text: '' })
    document.getElementById('question-editor')?.scrollIntoView({ behavior: 'smooth' })
  }

  function handleTypeChange(nextType) {
    setQForm((prev) => {
      let nextOptions = prev.options
      if (nextType === 'mcq_single') {
        // Ensure exactly one option is marked correct when switching to single-choice.
        const firstCorrect = prev.options.findIndex((o) => o.is_correct)
        const activeIndex = firstCorrect === -1 ? 0 : firstCorrect
        nextOptions = prev.options.map((o, idx) => ({ ...o, is_correct: idx === activeIndex }))
      }
      return { ...prev, type: nextType, options: nextOptions }
    })
    setQErrors({})
  }

  function updateOptionText(index, text) {
    setQForm((prev) => ({
      ...prev,
      options: prev.options.map((o, i) => (i === index ? { ...o, text } : o)),
    }))
  }

  function toggleOptionCorrect(index) {
    setQForm((prev) => {
      if (prev.type === 'mcq_single') {
        return {
          ...prev,
          options: prev.options.map((o, i) => ({ ...o, is_correct: i === index })),
        }
      }
      return {
        ...prev,
        options: prev.options.map((o, i) =>
          i === index ? { ...o, is_correct: !o.is_correct } : o
        ),
      }
    })
  }

  function addOption() {
    setQForm((prev) =>
      prev.options.length >= 10
        ? prev
        : { ...prev, options: [...prev.options, { text: '', is_correct: false }] }
    )
  }

  function removeOption(index) {
    setQForm((prev) => {
      if (prev.options.length <= 2) return prev
      const next = prev.options.filter((_, i) => i !== index)
      if (prev.type === 'mcq_single' && !next.some((o) => o.is_correct)) {
        next[0] = { ...next[0], is_correct: true }
      }
      return { ...prev, options: next }
    })
  }

  function updateAcceptedAnswer(index, value) {
    setQForm((prev) => ({
      ...prev,
      accepted_answers: prev.accepted_answers.map((a, i) => (i === index ? value : a)),
    }))
  }

  function addAcceptedAnswer() {
    setQForm((prev) =>
      prev.accepted_answers.length >= 20
        ? prev
        : { ...prev, accepted_answers: [...prev.accepted_answers, ''] }
    )
  }

  function removeAcceptedAnswer(index) {
    setQForm((prev) =>
      prev.accepted_answers.length <= 1
        ? prev
        : { ...prev, accepted_answers: prev.accepted_answers.filter((_, i) => i !== index) }
    )
  }

  async function handleQuestionSubmit(event) {
    event.preventDefault()
    const quiz = state.data?.quiz
    if (!quiz || !state.data.lesson.can_edit) return

    setSavingQuestion(true)
    setQErrors({})
    setQBanner({ type: '', text: '' })

    const isChoice = qForm.type === 'mcq_single' || qForm.type === 'mcq_multi'
    const payload = {
      type: qForm.type,
      prompt_md: qForm.prompt_md,
      code_snippet: qForm.code_snippet,
      points: qForm.points,
      explanation_md: qForm.explanation_md,
      case_sensitive: isChoice ? false : qForm.case_sensitive,
    }
    if (qForm.order_no !== '') payload.order_no = qForm.order_no
    if (isChoice) {
      payload.options = qForm.options
    } else {
      payload.accepted_answers = qForm.accepted_answers
    }

    try {
      if (editingQuestionId === null) {
        const res = await createInstructorQuestion(quiz.id, payload)
        setState((prev) => ({
          ...prev,
          data: {
            ...prev.data,
            quiz: res.quiz,
            questions: sortQuestions([...prev.data.questions, res.question]),
          },
        }))
        resetQuestionForm()
        setQBanner({ type: 'ok', text: 'Question added.' })
      } else {
        const res = await updateInstructorQuestion(editingQuestionId, payload)
        setState((prev) => ({
          ...prev,
          data: {
            ...prev.data,
            quiz: res.quiz,
            questions: sortQuestions(
              prev.data.questions.map((q) => (q.id === editingQuestionId ? res.question : q))
            ),
          },
        }))
        resetQuestionForm()
        setQBanner({ type: 'ok', text: 'Question updated.' })
      }
    } catch (err) {
      setQErrors(err.fields || {})
      if (!err.fields) setQBanner({ type: 'error', text: err.message })
    } finally {
      setSavingQuestion(false)
    }
  }

  async function handleDeleteQuestion(question) {
    const ok = window.confirm(`Delete question #${question.order_no}?`)
    if (!ok) return

    setDeletingQuestionId(question.id)
    setQBanner({ type: '', text: '' })
    try {
      const res = await deleteInstructorQuestion(question.id)
      setState((prev) => ({
        ...prev,
        data: {
          ...prev.data,
          quiz: res.quiz,
          questions: prev.data.questions.filter((q) => q.id !== question.id),
        },
      }))
      if (editingQuestionId === question.id) resetQuestionForm()
      setQBanner({ type: 'ok', text: 'Question deleted.' })
    } catch (err) {
      setQBanner({ type: 'error', text: err.message })
    } finally {
      setDeletingQuestionId(null)
    }
  }

  // ---------- Render ----------

  if (state.status === 'loading') return <PageSpinner />

  if (state.status === 'error') {
    return (
      <>
        <Link to="/instructor/paths" className="btn btn-link px-0 mb-2">
          ← Back to learning paths
        </Link>
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load quiz builder: {state.error}
          </div>
          <button
            type="button"
            className="btn btn-primary"
            onClick={() => setReloadKey((k) => k + 1)}
          >
            Try again
          </button>
        </div>
      </>
    )
  }

  const { lesson, quiz, questions } = state.data
  const readOnly = !lesson.can_edit
  const isChoice = qForm.type === 'mcq_single' || qForm.type === 'mcq_multi'

  return (
    <>
      <div className="d-flex flex-wrap gap-3 mb-2">
        <Link to={`/instructor/paths/${lesson.path_id}/lessons`} className="btn btn-link px-0">
          ← Back to lessons
        </Link>
        <Link to={`/instructor/lessons/${lesson.id}/edit`} className="btn btn-link px-0">
          Edit lesson Markdown
        </Link>
      </div>

      <div className="page-head">
        <div>
          <p className="tech-label mb-1">
            LESSON #{lesson.id} // QUIZ BUILDER — AUTHOR: {lesson.author_name}
          </p>
          <h1>{lesson.title}</h1>
        </div>
        {quiz ? (
          <div className="d-flex flex-wrap gap-2">
            <span className="tag tag--lime">PASS {quiz.pass_percent}%</span>
            <span className="tag">
              {questions.length} Qs · {quiz.total_marks} PTS
            </span>
          </div>
        ) : (
          <span className="tag tag--dark">NO QUIZ YET</span>
        )}
      </div>

      {readOnly && (
        <div className="alert alert-info" role="status">
          Read-only view: this lesson was created by <strong>{lesson.author_name}</strong>.
          Instructors can only edit quizzes on lessons they created.
        </div>
      )}

      {/* Section 1: Quiz settings */}
      <section className="panel mb-4">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <p className="tech-label mb-1">01 // QUIZ SETTINGS</p>
            <h2 className="h5 mb-0">{quiz ? 'Quiz configuration' : 'Create quiz for this lesson'}</h2>
          </div>
          {quiz && !readOnly && (
            <button
              type="button"
              className="btn btn-outline-danger btn-sm"
              disabled={deletingQuiz}
              onClick={handleDeleteQuiz}
            >
              {deletingQuiz ? 'Deleting…' : 'Delete quiz'}
            </button>
          )}
        </div>

        {quizBanner.text && (
          <div
            className={`alert ${quizBanner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
            role="alert"
          >
            {quizBanner.text}
          </div>
        )}

        {!quiz && readOnly ? (
          <p className="text-secondary mb-0">This lesson does not have a quiz yet.</p>
        ) : (
          <form onSubmit={handleQuizSubmit}>
            <div className="row g-3 align-items-start">
              <div className="col-md-7">
                <FormField
                  id="quiz_title"
                  label="Quiz title"
                  required
                  minLength={3}
                  maxLength={200}
                  disabled={readOnly}
                  value={quizForm.title}
                  onChange={(e) => setQuizForm((c) => ({ ...c, title: e.target.value }))}
                  error={quizErrors.title}
                />
              </div>

              <div className="col-md-3">
                <FormField
                  id="pass_percent"
                  label="Pass mark (%)"
                  type="number"
                  required
                  min={1}
                  max={100}
                  disabled={readOnly}
                  value={quizForm.pass_percent}
                  onChange={(e) => setQuizForm((c) => ({ ...c, pass_percent: e.target.value }))}
                  error={quizErrors.pass_percent}
                />
              </div>

              {!readOnly && (
                <div className="col-md-2 d-flex align-items-end" style={{ paddingTop: '1.75rem' }}>
                  <button type="submit" className="btn btn-primary w-100" disabled={savingQuiz}>
                    {savingQuiz ? 'Saving…' : quiz ? 'Save' : 'Create'}
                  </button>
                </div>
              )}
            </div>
          </form>
        )}
      </section>

      {/* Section 2: Question editor (only once a quiz exists and actor can edit) */}
      {quiz && !readOnly && (
        <section id="question-editor" className="panel mb-4">
          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
              <p className="tech-label mb-1">
                {editingQuestionId === null
                  ? '02 // ADD QUESTION'
                  : `02 // EDITING QUESTION #${editingQuestionId}`}
              </p>
              <h2 className="h5 mb-0">
                {editingQuestionId === null ? 'New question' : 'Edit question'}
              </h2>
            </div>
            {editingQuestionId !== null && (
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                onClick={resetQuestionForm}
              >
                Cancel edit
              </button>
            )}
          </div>

          {qBanner.text && (
            <div
              className={`alert ${qBanner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
              role="alert"
            >
              {qBanner.text}
            </div>
          )}

          <form onSubmit={handleQuestionSubmit}>
            <div className="row g-3">
              <div className="col-md-6">
                <div className="mb-3">
                  <label htmlFor="q_type" className="form-label">
                    Question type
                  </label>
                  <select
                    id="q_type"
                    className={`form-select${qErrors.type ? ' is-invalid' : ''}`}
                    value={qForm.type}
                    onChange={(e) => handleTypeChange(e.target.value)}
                  >
                    <option value="mcq_single">Single choice (one right answer)</option>
                    <option value="mcq_multi">Multiple choice (all right answers)</option>
                    <option value="fill_blank">Fill in the blank (typed answer)</option>
                    <option value="output_prediction">Output prediction (code + exact output)</option>
                  </select>
                  {qErrors.type && <div className="invalid-feedback">{qErrors.type}</div>}
                </div>
              </div>

              <div className="col-md-3">
                <FormField
                  id="q_points"
                  label="Points"
                  type="number"
                  required
                  min={1}
                  max={100}
                  value={qForm.points}
                  onChange={(e) => setQForm((c) => ({ ...c, points: e.target.value }))}
                  error={qErrors.points}
                />
              </div>

              <div className="col-md-3">
                <FormField
                  id="q_order"
                  label="Order #"
                  type="number"
                  min={1}
                  max={9999}
                  hint="Blank = end"
                  value={qForm.order_no}
                  onChange={(e) => setQForm((c) => ({ ...c, order_no: e.target.value }))}
                  error={qErrors.order_no}
                />
              </div>

              <div className="col-12">
                <div className="mb-3">
                  <label htmlFor="prompt_md" className="form-label">
                    Question prompt (Markdown supported)
                  </label>
                  <textarea
                    id="prompt_md"
                    rows={3}
                    required
                    minLength={3}
                    maxLength={2000}
                    className={`form-control${qErrors.prompt_md ? ' is-invalid' : ''}`}
                    placeholder="Ask a clear question…"
                    value={qForm.prompt_md}
                    onChange={(e) => setQForm((c) => ({ ...c, prompt_md: e.target.value }))}
                  />
                  {qErrors.prompt_md && <div className="invalid-feedback">{qErrors.prompt_md}</div>}
                </div>
              </div>

              <div className="col-12">
                <div className="mb-3">
                  <label htmlFor="code_snippet" className="form-label">
                    Java code snippet{' '}
                    {qForm.type === 'output_prediction' ? '(required)' : '(optional)'}
                  </label>
                  <textarea
                    id="code_snippet"
                    rows={4}
                    required={qForm.type === 'output_prediction'}
                    className={`form-control qb-code-input${
                      qErrors.code_snippet ? ' is-invalid' : ''
                    }`}
                    placeholder="System.out.println(7 / 2);"
                    value={qForm.code_snippet}
                    onChange={(e) => setQForm((c) => ({ ...c, code_snippet: e.target.value }))}
                  />
                  {qErrors.code_snippet && (
                    <div className="invalid-feedback">{qErrors.code_snippet}</div>
                  )}
                </div>
              </div>
            </div>

            {/* Choice options (mcq_single / mcq_multi) */}
            {isChoice && (
              <div className="mb-3">
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                  <span className="form-label mb-0">
                    Answer options (
                    {qForm.type === 'mcq_single'
                      ? 'select the 1 correct option'
                      : 'tick all correct options'}
                    )
                  </span>
                  <button
                    type="button"
                    className="btn btn-outline-primary btn-sm"
                    disabled={qForm.options.length >= 10}
                    onClick={addOption}
                  >
                    + Add option
                  </button>
                </div>

                {qErrors.options && (
                  <div className="alert alert-danger py-2 mb-2" role="alert">
                    {qErrors.options}
                  </div>
                )}

                <div className="qb-list">
                  {qForm.options.map((opt, idx) => (
                    <div key={idx} className="qb-row">
                      <label className="qb-correct-pick">
                        <input
                          type={qForm.type === 'mcq_single' ? 'radio' : 'checkbox'}
                          name="correct_option"
                          checked={opt.is_correct}
                          onChange={() => toggleOptionCorrect(idx)}
                          aria-label={`Mark option ${idx + 1} as correct`}
                        />
                        <span className="small fw-bold">{opt.is_correct ? 'Right' : 'Wrong'}</span>
                      </label>

                      <input
                        type="text"
                        required
                        maxLength={500}
                        className="form-control"
                        placeholder={`Option ${idx + 1}`}
                        aria-label={`Option ${idx + 1} text`}
                        value={opt.text}
                        onChange={(e) => updateOptionText(idx, e.target.value)}
                      />

                      <button
                        type="button"
                        className="btn btn-outline-danger btn-sm"
                        disabled={qForm.options.length <= 2}
                        onClick={() => removeOption(idx)}
                      >
                        Remove
                      </button>
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* Accepted answers (fill_blank / output_prediction) */}
            {!isChoice && (
              <div className="mb-3">
                <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                  <span className="form-label mb-0">Accepted answers</span>
                  <button
                    type="button"
                    className="btn btn-outline-primary btn-sm"
                    disabled={qForm.accepted_answers.length >= 20}
                    onClick={addAcceptedAnswer}
                  >
                    + Add accepted answer
                  </button>
                </div>

                {qErrors.accepted_answers && (
                  <div className="alert alert-danger py-2 mb-2" role="alert">
                    {qErrors.accepted_answers}
                  </div>
                )}

                <div className="qb-list mb-3">
                  {qForm.accepted_answers.map((ans, idx) => (
                    <div key={idx} className="qb-row qb-row--answer">
                      <textarea
                        rows={qForm.type === 'output_prediction' ? 2 : 1}
                        required
                        maxLength={500}
                        className="form-control qb-code-input"
                        placeholder={
                          qForm.type === 'output_prediction'
                            ? 'Exact printed output (supports multiple lines)'
                            : `Accepted answer ${idx + 1}`
                        }
                        aria-label={`Accepted answer ${idx + 1}`}
                        value={ans}
                        onChange={(e) => updateAcceptedAnswer(idx, e.target.value)}
                      />

                      <button
                        type="button"
                        className="btn btn-outline-danger btn-sm"
                        disabled={qForm.accepted_answers.length <= 1}
                        onClick={() => removeAcceptedAnswer(idx)}
                      >
                        Remove
                      </button>
                    </div>
                  ))}
                </div>

                <label className="check-row">
                  <input
                    type="checkbox"
                    checked={qForm.case_sensitive}
                    onChange={(e) => setQForm((c) => ({ ...c, case_sensitive: e.target.checked }))}
                  />
                  <span>
                    <strong>Case sensitive</strong>
                    <span className="d-block small text-secondary">
                      When ticked, &ldquo;String&rdquo; and &ldquo;string&rdquo; are treated as
                      different answers.
                    </span>
                  </span>
                </label>
              </div>
            )}

            <div className="mb-3">
              <label htmlFor="explanation_md" className="form-label">
                Explanation shown after answering (optional)
              </label>
              <textarea
                id="explanation_md"
                rows={2}
                maxLength={2000}
                className={`form-control${qErrors.explanation_md ? ' is-invalid' : ''}`}
                placeholder="Explain why the correct answer works…"
                value={qForm.explanation_md}
                onChange={(e) => setQForm((c) => ({ ...c, explanation_md: e.target.value }))}
              />
              {qErrors.explanation_md && (
                <div className="invalid-feedback">{qErrors.explanation_md}</div>
              )}
            </div>

            <button type="submit" className="btn btn-primary" disabled={savingQuestion}>
              {savingQuestion
                ? 'Saving…'
                : editingQuestionId === null
                  ? 'Add question'
                  : 'Save question'}
            </button>
          </form>
        </section>
      )}

      {/* Section 3: Existing questions list */}
      {quiz && (
        <section className="panel">
          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <p className="tech-label mb-0">
              QUESTIONS ({questions.length}) · TOTAL {quiz.total_marks} MARKS
            </p>
            {questions.length === 0 && (
              <span className="tag tag--dark">QUIZ HIDDEN FROM LEARNERS UNTIL ≥ 1 QUESTION</span>
            )}
          </div>

          {questions.length === 0 ? (
            <p className="text-secondary mb-0">No questions yet. Add one above to activate this quiz.</p>
          ) : (
            <ol className="qb-cards">
              {questions.map((q) => (
                <li key={q.id} className="qb-card">
                  <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div className="d-flex flex-wrap align-items-center gap-2">
                      <span className="tag tag--dark">#{q.order_no}</span>
                      <span className="tag tag--lime">{TYPE_LABELS[q.type] || q.type}</span>
                      <span className="tag">
                        {q.points} {q.points === 1 ? 'PT' : 'PTS'}
                      </span>
                      {q.case_sensitive && <span className="tag">CASE SENSITIVE</span>}
                    </div>

                    {!readOnly && (
                      <div className="d-flex gap-2">
                        <button
                          type="button"
                          className="btn btn-outline-primary btn-sm"
                          onClick={() => startEditQuestion(q)}
                        >
                          Edit
                        </button>
                        <button
                          type="button"
                          className="btn btn-outline-danger btn-sm"
                          disabled={deletingQuestionId === q.id}
                          onClick={() => handleDeleteQuestion(q)}
                        >
                          {deletingQuestionId === q.id ? '…' : 'Delete'}
                        </button>
                      </div>
                    )}
                  </div>

                  <MarkdownContent>{q.prompt_md}</MarkdownContent>

                  {q.code_snippet && (
                    <pre className="result-pre mt-2 mb-2">
                      <code>{q.code_snippet}</code>
                    </pre>
                  )}

                  {q.options && q.options.length > 0 && (
                    <ul className="qb-preview-opts">
                      {q.options.map((opt) => (
                        <li key={opt.id} className={opt.is_correct ? 'is-right' : ''}>
                          <span className="me-2">{opt.is_correct ? '✔' : '○'}</span>
                          <span>{opt.text}</span>
                        </li>
                      ))}
                    </ul>
                  )}

                  {q.accepted_answers && q.accepted_answers.length > 0 && (
                    <div className="d-flex flex-wrap align-items-center gap-2 mt-2">
                      <span className="tech-label">ACCEPTED:</span>
                      {q.accepted_answers.map((ans, idx) => (
                        <code key={idx} className="qb-ans-chip">
                          {ans}
                        </code>
                      ))}
                    </div>
                  )}

                  {q.explanation_md && (
                    <div className="small text-secondary mt-2 pt-2 border-top">
                      <strong>Explanation:</strong> {q.explanation_md}
                    </div>
                  )}
                </li>
              ))}
            </ol>
          )}
        </section>
      )}
    </>
  )
}