import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import {
  createInstructorTest,
  deleteInstructorExercise,
  deleteInstructorTest,
  generateInstructorTests,
  getInstructorExercise,
  publishInstructorExercise,
  unpublishInstructorExercise,
  updateInstructorExercise,
  updateInstructorTest,
  validateInstructorReference,
} from '../../api/instructor.js'
import FormField from '../../components/FormField.jsx'
import MarkdownContent from '../../components/MarkdownContent.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'

function emptyTestForm() {
  return {
    stdin: '',
    expected_stdout: '',
    is_hidden: false,
    weight: '1',
    compare_mode: 'trim',
    category: 'typical',
    status: 'approved',
    order_no: '',
  }
}

function formFromExercise(ex) {
  return {
    title: ex.title,
    instructions_md: ex.instructions_md,
    starter_code: ex.starter_code || '',
    reference_solution: ex.reference_solution || '',
    language_id: String(ex.language_id),
    difficulty: ex.difficulty,
    xp_reward: String(ex.xp_reward),
    time_limit_ms: String(ex.time_limit_ms),
    memory_limit_kb: String(ex.memory_limit_kb),
  }
}

function statusTagClass(status) {
  if (status === 'passed') return 'tag tag--lime'
  return 'tag tag--danger'
}

export default function InstructorExerciseBuilderPage() {
  const { exerciseId } = useParams()
  const navigate = useNavigate()

  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  // Exercise settings form
  const [form, setForm] = useState(null)
  const [savedSnapshot, setSavedSnapshot] = useState('')
  const [mdPane, setMdPane] = useState('write')
  const [exErrors, setExErrors] = useState({})
  const [exBanner, setExBanner] = useState({ type: '', text: '' })
  const [savingEx, setSavingEx] = useState(false)
  const [deletingEx, setDeletingEx] = useState(false)

  // Validation & publish
  const [validating, setValidating] = useState(false)
  const [publishing, setPublishing] = useState(false)
  const [validation, setValidation] = useState(null)
  const [pubBanner, setPubBanner] = useState({ type: '', text: '' })

  // AI test generation
  const [aiForm, setAiForm] = useState({ count: '6', io_notes: '' })
  const [aiErrors, setAiErrors] = useState({})
  const [aiBanner, setAiBanner] = useState({ type: '', text: '' })
  const [aiReport, setAiReport] = useState(null)
  const [aiReasonsById, setAiReasonsById] = useState({})
  const [generatingAi, setGeneratingAi] = useState(false)

  // Test-case form
  const [editingTestId, setEditingTestId] = useState(null)
  const [testForm, setTestForm] = useState(emptyTestForm)
  const [testErrors, setTestErrors] = useState({})
  const [testBanner, setTestBanner] = useState({ type: '', text: '' })
  const [savingTest, setSavingTest] = useState(false)
  const [busyTestId, setBusyTestId] = useState(null)
  const [approvingAll, setApprovingAll] = useState(false)

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading', data: null, error: '' })
    setValidation(null)
    setPubBanner({ type: '', text: '' })
    setExBanner({ type: '', text: '' })
    setAiBanner({ type: '', text: '' })
    setAiReport(null)
    setAiReasonsById({})
    setTestBanner({ type: '', text: '' })
    setEditingTestId(null)
    setTestForm(emptyTestForm())

    getInstructorExercise(exerciseId)
      .then((data) => {
        if (cancelled) return
        const nextForm = formFromExercise(data.exercise)
        setState({ status: 'ok', data, error: '' })
        setForm(nextForm)
        setSavedSnapshot(JSON.stringify(nextForm))
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [exerciseId, reloadKey])

  const isDirty = form !== null && JSON.stringify(form) !== savedSnapshot

  // ---------- Exercise handlers ----------

  async function handleSaveExercise(event) {
    event.preventDefault()
    if (!state.data?.exercise.can_edit) return

    setSavingEx(true)
    setExErrors({})
    setExBanner({ type: '', text: '' })

    try {
      const res = await updateInstructorExercise(exerciseId, {
        title: form.title,
        instructions_md: form.instructions_md,
        starter_code: form.starter_code,
        reference_solution: form.reference_solution,
        language_id: form.language_id,
        difficulty: form.difficulty,
        xp_reward: form.xp_reward,
        time_limit_ms: form.time_limit_ms,
        memory_limit_kb: form.memory_limit_kb,
      })
      const nextForm = formFromExercise(res.exercise)
      setState((prev) => ({ ...prev, data: res }))
      setForm(nextForm)
      setSavedSnapshot(JSON.stringify(nextForm))
      setExBanner({ type: 'ok', text: 'Exercise saved.' })
    } catch (err) {
      setExErrors(err.fields || {})
      if (!err.fields) setExBanner({ type: 'error', text: err.message })
    } finally {
      setSavingEx(false)
    }
  }

  async function handleDeleteExercise() {
    const ex = state.data?.exercise
    if (!ex) return
    const ok = window.confirm(
      `Delete coding exercise "${ex.title}" and all ${state.data.tests.length} test case(s)?`
    )
    if (!ok) return

    setDeletingEx(true)
    try {
      await deleteInstructorExercise(ex.id)
      navigate(`/instructor/lessons/${ex.lesson_id}/exercises`, { replace: true })
    } catch (err) {
      setExBanner({ type: 'error', text: err.message })
      setDeletingEx(false)
    }
  }

  // ---------- Validate & publish handlers ----------

  async function handleValidate(scope = 'all') {
    setValidating(true)
    setPubBanner({ type: '', text: '' })
    try {
      const res = await validateInstructorReference(exerciseId, scope)
      setValidation(res.validation)
      setState((prev) => ({ ...prev, data: { ...prev.data, checklist: res.checklist } }))
      setPubBanner({
        type: res.validation.passed ? 'ok' : 'error',
        text: res.validation.passed
          ? `Reference solution passed all ${res.validation.tests_total} ${scope} test(s).`
          : `Reference solution passed ${res.validation.tests_passed} of ${res.validation.tests_total} test(s). See details below.`,
      })
    } catch (err) {
      setPubBanner({ type: 'error', text: err.message })
    } finally {
      setValidating(false)
    }
  }

  async function handlePublish() {
    setPublishing(true)
    setPubBanner({ type: '', text: '' })
    try {
      const res = await publishInstructorExercise(exerciseId)
      setValidation(res.validation)
      setState((prev) => ({
        ...prev,
        data: { ...prev.data, exercise: res.exercise, checklist: res.checklist },
      }))
      setPubBanner({
        type: res.published ? 'ok' : 'error',
        text: res.message,
      })
    } catch (err) {
      setPubBanner({ type: 'error', text: err.message })
    } finally {
      setPublishing(false)
    }
  }

  async function handleUnpublish() {
    setPublishing(true)
    setPubBanner({ type: '', text: '' })
    try {
      const res = await unpublishInstructorExercise(exerciseId)
      setState((prev) => ({
        ...prev,
        data: { ...prev.data, exercise: res.exercise, checklist: res.checklist },
      }))
      setPubBanner({
        type: 'ok',
        text: 'Exercise unpublished. Learners can no longer see it.',
      })
    } catch (err) {
      setPubBanner({ type: 'error', text: err.message })
    } finally {
      setPublishing(false)
    }
  }

  // ---------- AI test-generation handler ----------

  async function handleGenerateAiTests(event) {
    event.preventDefault()
    if (!state.data?.exercise.can_edit) return

    setGeneratingAi(true)
    setAiErrors({})
    setAiBanner({ type: '', text: '' })
    setAiReport(null)

    try {
      const res = await generateInstructorTests(exerciseId, {
        count: aiForm.count,
        io_notes: aiForm.io_notes,
      })
      setState((prev) => ({
        ...prev,
        data: { ...prev.data, tests: res.tests, checklist: res.checklist },
      }))
      setAiReport(res)

      if (res.created_tests && res.created_tests.length > 0) {
        setAiReasonsById((prev) => {
          const next = { ...prev }
          for (const item of res.created_tests) {
            if (item.reason) next[item.id] = item.reason
          }
          return next
        })
      }

      if (res.created_count > 0) {
        setAiBanner({
          type: 'ok',
          text: `Generated ${res.created_count} draft test case(s) with Judge0-verified outputs (${res.model}). Review and approve them in the table below.`,
        })
      } else {
        setAiBanner({
          type: 'error',
          text: 'No new draft tests were saved. Check discarded inputs or duplicate counts below.',
        })
      }
    } catch (err) {
      setAiErrors(err.fields || {})
      if (!err.fields) setAiBanner({ type: 'error', text: err.message })
    } finally {
      setGeneratingAi(false)
    }
  }

  // ---------- Test-case handlers ----------

  function resetTestForm() {
    setEditingTestId(null)
    setTestForm(emptyTestForm())
    setTestErrors({})
  }

  function startEditTest(test) {
    setEditingTestId(test.id)
    setTestForm({
      stdin: test.stdin,
      expected_stdout: test.expected_stdout,
      is_hidden: Boolean(test.is_hidden),
      weight: String(test.weight),
      compare_mode: test.compare_mode,
      category: test.category || '',
      status: test.status,
      order_no: String(test.order_no),
    })
    setTestErrors({})
    setTestBanner({ type: '', text: '' })
    document.getElementById('test-editor')?.scrollIntoView({ behavior: 'smooth' })
  }

  async function handleTestSubmit(event) {
    event.preventDefault()
    if (!state.data?.exercise.can_edit) return

    setSavingTest(true)
    setTestErrors({})
    setTestBanner({ type: '', text: '' })

    const payload = {
      stdin: testForm.stdin,
      expected_stdout: testForm.expected_stdout,
      is_hidden: testForm.is_hidden,
      weight: testForm.weight,
      compare_mode: testForm.compare_mode,
      category: testForm.category === '' ? null : testForm.category,
      status: testForm.status,
    }
    if (testForm.order_no !== '') payload.order_no = testForm.order_no

    try {
      if (editingTestId === null) {
        const res = await createInstructorTest(exerciseId, payload)
        setState((prev) => ({
          ...prev,
          data: { ...prev.data, tests: res.tests, checklist: res.checklist },
        }))
        resetTestForm()
        setTestBanner({ type: 'ok', text: 'Test case added.' })
      } else {
        const res = await updateInstructorTest(editingTestId, payload)
        setState((prev) => ({
          ...prev,
          data: { ...prev.data, tests: res.tests, checklist: res.checklist },
        }))
        resetTestForm()
        setTestBanner({ type: 'ok', text: 'Test case updated.' })
      }
    } catch (err) {
      setTestErrors(err.fields || {})
      if (!err.fields) setTestBanner({ type: 'error', text: err.message })
    } finally {
      setSavingTest(false)
    }
  }

  async function handleToggleTestStatus(test) {
    setBusyTestId(test.id)
    setTestBanner({ type: '', text: '' })
    const nextStatus = test.status === 'approved' ? 'draft' : 'approved'

    try {
      const res = await updateInstructorTest(test.id, { status: nextStatus })
      setState((prev) => ({
        ...prev,
        data: { ...prev.data, tests: res.tests, checklist: res.checklist },
      }))
      setTestBanner({
        type: 'ok',
        text: `Test #${test.order_no} marked as ${nextStatus}.`,
      })
    } catch (err) {
      setTestBanner({ type: 'error', text: err.message })
    } finally {
      setBusyTestId(null)
    }
  }

  async function handleApproveAllDrafts() {
    const drafts = (state.data?.tests || []).filter((t) => t.status === 'draft')
    if (drafts.length === 0) return

    setApprovingAll(true)
    setTestBanner({ type: '', text: '' })
    let approved = 0

    try {
      for (const draft of drafts) {
        const res = await updateInstructorTest(draft.id, { status: 'approved' })
        setState((prev) => ({
          ...prev,
          data: { ...prev.data, tests: res.tests, checklist: res.checklist },
        }))
        approved++
      }
      setTestBanner({
        type: 'ok',
        text: `Approved ${approved} draft test case(s).`,
      })
    } catch (err) {
      setTestBanner({
        type: 'error',
        text: `Approved ${approved} of ${drafts.length} drafts before an error: ${err.message}`,
      })
    } finally {
      setApprovingAll(false)
    }
  }

  async function handleDeleteTest(test) {
    const ok = window.confirm(`Delete test case #${test.order_no}?`)
    if (!ok) return

    setBusyTestId(test.id)
    setTestBanner({ type: '', text: '' })
    try {
      const res = await deleteInstructorTest(test.id)
      setState((prev) => ({
        ...prev,
        data: { ...prev.data, tests: res.tests, checklist: res.checklist },
      }))
      if (editingTestId === test.id) resetTestForm()
      setTestBanner({ type: 'ok', text: `Deleted test #${test.order_no}.` })
    } catch (err) {
      setTestBanner({ type: 'error', text: err.message })
    } finally {
      setBusyTestId(null)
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
            Could not load coding exercise: {state.error}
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

  const { exercise, tests, checklist, languages } = state.data
  const readOnly = !exercise.can_edit

  return (
    <>
      <div className="d-flex flex-wrap gap-3 mb-2">
        <Link
          to={`/instructor/lessons/${exercise.lesson_id}/exercises`}
          className="btn btn-link px-0"
        >
          ← Back to lesson exercises
        </Link>
        <Link to={`/instructor/lessons/${exercise.lesson_id}/edit`} className="btn btn-link px-0">
          Edit lesson Markdown
        </Link>
      </div>

      <div className="page-head">
        <div>
          <p className="tech-label mb-1">
            EXERCISE #{exercise.id} // {exercise.lesson_title} — AUTHOR: {exercise.author_name}
          </p>
          <h1>{exercise.title}</h1>
        </div>
        <div className="d-flex flex-wrap align-items-center gap-2">
          <span className={exercise.is_published ? 'tag tag--lime' : 'tag tag--dark'}>
            {exercise.is_published ? 'Published' : 'Draft'}
          </span>
          {!readOnly && (
            <button
              type="button"
              className="btn btn-outline-danger btn-sm"
              disabled={deletingEx}
              onClick={handleDeleteExercise}
            >
              {deletingEx ? 'Deleting…' : 'Delete exercise'}
            </button>
          )}
        </div>
      </div>

      {readOnly && (
        <div className="alert alert-info" role="status">
          Read-only view: this exercise was created by <strong>{exercise.author_name}</strong>.
          Instructors can only edit exercises they created.
        </div>
      )}

      {/* Section 1: Publish checklist & Judge0 validation */}
      <section className="panel panel--dark mb-4">
        <div className="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
          <div>
            <p className="tech-label mb-1">01 // SANDBOX VALIDATION &amp; PUBLISHING</p>
            <h2 className="h5 mb-0">Publish checklist</h2>
          </div>

          {!readOnly && (
            <div className="d-flex flex-wrap gap-2">
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                disabled={validating || publishing || generatingAi || tests.length === 0}
                onClick={() => handleValidate('all')}
              >
                {validating ? 'Running…' : 'Validate all tests'}
              </button>
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                disabled={validating || publishing || generatingAi || checklist.approved_count === 0}
                onClick={() => handleValidate('approved')}
              >
                Validate approved
              </button>
              {exercise.is_published ? (
                <button
                  type="button"
                  className="btn btn-outline-danger btn-sm"
                  disabled={publishing || validating || generatingAi}
                  onClick={handleUnpublish}
                >
                  {publishing ? 'Updating…' : 'Unpublish'}
                </button>
              ) : (
                <button
                  type="button"
                  className="btn btn-primary btn-sm"
                  disabled={publishing || validating || generatingAi || !checklist.meets_minimum}
                  onClick={handlePublish}
                >
                  {publishing ? 'Checking & publishing…' : 'Validate & Publish'}
                </button>
              )}
            </div>
          )}
        </div>

        <div className="ex-checklist">
          <span className={`ex-check-item${checklist.has_reference_solution ? ' is-ok' : ''}`}>
            {checklist.has_reference_solution ? '✔' : '○'} Reference solution saved
          </span>
          <span
            className={`ex-check-item${
              checklist.approved_count >= checklist.min_approved_required ? ' is-ok' : ''
            }`}
          >
            {checklist.approved_count >= checklist.min_approved_required ? '✔' : '○'}{' '}
            {checklist.approved_count}/{checklist.min_approved_required} approved tests (min)
          </span>
          <span
            className={`ex-check-item${
              checklist.approved_count >= checklist.recommended_total ? ' is-ok' : ''
            }`}
          >
            {checklist.approved_count >= checklist.recommended_total ? '✔' : '○'}{' '}
            {checklist.approved_count}/{checklist.recommended_total} recommended tests
          </span>
          <span
            className={`ex-check-item${
              checklist.hidden_percent >= checklist.recommended_hidden_percent ? ' is-ok' : ''
            }`}
          >
            {checklist.hidden_percent >= checklist.recommended_hidden_percent ? '✔' : '○'}{' '}
            {checklist.hidden_percent}% hidden (rec. ≥{checklist.recommended_hidden_percent}%)
          </span>
          <span className={`ex-check-item${checklist.has_boundary_case ? ' is-ok' : ''}`}>
            {checklist.has_boundary_case ? '✔' : '○'} Boundary case included
          </span>
        </div>

        {isDirty && !readOnly && (
          <div className="alert alert-info mt-3 mb-0">
            You have unsaved changes in the exercise form below. Save the exercise first so Judge0
            and AI use your latest reference solution and instructions.
          </div>
        )}

        {pubBanner.text && (
          <div
            className={`alert mt-3 mb-0 ${
              pubBanner.type === 'error' ? 'alert-danger' : 'alert-ok'
            }`}
            role="alert"
          >
            {pubBanner.text}
          </div>
        )}

        {validation && (
          <div className="mt-3">
            <p className="tech-label mb-2">
              JUDGE0 RESULT: {validation.tests_passed} / {validation.tests_total} PASSED
            </p>

            {validation.compile_output && (
              <pre className="result-pre result-pre--error mb-3">
                <code>{validation.compile_output}</code>
              </pre>
            )}

            <ul className="result-list">
              {validation.results.map((res) => (
                <li
                  key={res.test_id}
                  className={`result-row${res.status === 'passed' ? ' is-pass' : ''}`}
                >
                  <details open={res.status !== 'passed'}>
                    <summary className="result-head">
                      <span className={statusTagClass(res.status)}>
                        {res.status.replace('_', ' ')}
                      </span>
                      <strong>Test #{res.order_no}</strong>
                      <span className="tag">{res.hidden ? 'Hidden' : 'Visible'}</span>
                      <span className="tag">{res.approval_status}</span>
                      {res.time_ms !== null && (
                        <span className="small text-secondary ms-auto">
                          {res.time_ms} ms
                          {res.memory_kb !== null ? ` · ${Math.round(res.memory_kb / 1024)} MB` : ''}
                        </span>
                      )}
                    </summary>
                    <div className="result-body">
                      <div className="row g-2">
                        <div className="col-md-4">
                          <div className="tech-label mb-1">STDIN</div>
                          <pre className="result-pre">
                            <code>{res.stdin === '' ? '(empty)' : res.stdin}</code>
                          </pre>
                        </div>
                        <div className="col-md-4">
                          <div className="tech-label mb-1">EXPECTED</div>
                          <pre className="result-pre">
                            <code>
                              {res.expected_stdout === '' ? '(empty)' : res.expected_stdout}
                            </code>
                          </pre>
                        </div>
                        <div className="col-md-4">
                          <div className="tech-label mb-1">ACTUAL</div>
                          <pre className="result-pre">
                            <code>{res.actual_stdout === '' ? '(empty)' : res.actual_stdout}</code>
                          </pre>
                        </div>
                      </div>
                      {res.stderr && (
                        <>
                          <div className="tech-label mb-1">ERROR OUTPUT</div>
                          <pre className="result-pre result-pre--error mb-0">
                            <code>{res.stderr}</code>
                          </pre>
                        </>
                      )}
                    </div>
                  </details>
                </li>
              ))}
            </ul>
          </div>
        )}
      </section>

      {/* Section 2: Exercise settings, instructions & code */}
      <section className="panel mb-4">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <p className="tech-label mb-1">02 // EXERCISE DETAILS</p>
            <h2 className="h5 mb-0">Prompt, starter code &amp; reference solution</h2>
          </div>
          {isDirty && !readOnly && <span className="tag tag--lime">UNSAVED CHANGES</span>}
        </div>

        {exBanner.text && (
          <div
            className={`alert ${exBanner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
            role="alert"
          >
            {exBanner.text}
          </div>
        )}

        <form onSubmit={handleSaveExercise}>
          <div className="row g-3">
            <div className="col-md-6">
              <FormField
                id="title"
                label="Exercise title"
                required
                minLength={3}
                maxLength={200}
                disabled={readOnly}
                value={form.title}
                onChange={(e) => setForm((c) => ({ ...c, title: e.target.value }))}
                error={exErrors.title}
              />
            </div>

            <div className="col-md-3">
              <div className="mb-3">
                <label htmlFor="language_id" className="form-label">
                  Language
                </label>
                <select
                  id="language_id"
                  disabled={readOnly}
                  className={`form-select${exErrors.language_id ? ' is-invalid' : ''}`}
                  value={form.language_id}
                  onChange={(e) => setForm((c) => ({ ...c, language_id: e.target.value }))}
                >
                  {languages.map((lang) => (
                    <option key={lang.id} value={lang.id}>
                      {lang.name}
                    </option>
                  ))}
                </select>
                {exErrors.language_id && (
                  <div className="invalid-feedback">{exErrors.language_id}</div>
                )}
              </div>
            </div>

            <div className="col-md-3">
              <div className="mb-3">
                <label htmlFor="difficulty" className="form-label">
                  Difficulty
                </label>
                <select
                  id="difficulty"
                  disabled={readOnly}
                  className={`form-select${exErrors.difficulty ? ' is-invalid' : ''}`}
                  value={form.difficulty}
                  onChange={(e) => setForm((c) => ({ ...c, difficulty: e.target.value }))}
                >
                  <option value="easy">Easy</option>
                  <option value="medium">Medium</option>
                  <option value="hard">Hard</option>
                </select>
                {exErrors.difficulty && (
                  <div className="invalid-feedback">{exErrors.difficulty}</div>
                )}
              </div>
            </div>

            <div className="col-md-4">
              <FormField
                id="xp_reward"
                label="XP reward"
                type="number"
                required
                min={0}
                max={500}
                disabled={readOnly}
                value={form.xp_reward}
                onChange={(e) => setForm((c) => ({ ...c, xp_reward: e.target.value }))}
                error={exErrors.xp_reward}
              />
            </div>

            <div className="col-md-4">
              <FormField
                id="time_limit_ms"
                label="Time limit (ms)"
                type="number"
                required
                min={500}
                max={15000}
                disabled={readOnly}
                value={form.time_limit_ms}
                onChange={(e) => setForm((c) => ({ ...c, time_limit_ms: e.target.value }))}
                error={exErrors.time_limit_ms}
              />
            </div>

            <div className="col-md-4">
              <FormField
                id="memory_limit_kb"
                label="Memory limit (KB)"
                type="number"
                required
                min={32768}
                max={524288}
                disabled={readOnly}
                value={form.memory_limit_kb}
                onChange={(e) => setForm((c) => ({ ...c, memory_limit_kb: e.target.value }))}
                error={exErrors.memory_limit_kb}
              />
            </div>
          </div>

          <div className="d-flex justify-content-between align-items-center mb-2">
            <label htmlFor="instructions_md" className="form-label mb-0">
              Instructions (Markdown)
            </label>
            <div className="seg" role="group" aria-label="Instructions view">
              <button
                type="button"
                aria-pressed={mdPane === 'write'}
                onClick={() => setMdPane('write')}
              >
                Write
              </button>
              <button
                type="button"
                aria-pressed={mdPane === 'preview'}
                onClick={() => setMdPane('preview')}
              >
                Preview
              </button>
            </div>
          </div>

          {mdPane === 'write' ? (
            <div className="mb-3">
              <textarea
                id="instructions_md"
                rows={6}
                required
                minLength={10}
                disabled={readOnly}
                className={`form-control qb-code-input${
                  exErrors.instructions_md ? ' is-invalid' : ''
                }`}
                value={form.instructions_md}
                onChange={(e) => setForm((c) => ({ ...c, instructions_md: e.target.value }))}
              />
              {exErrors.instructions_md && (
                <div className="invalid-feedback">{exErrors.instructions_md}</div>
              )}
            </div>
          ) : (
            <div className="ex-md-preview mb-3">
              {form.instructions_md.trim() ? (
                <MarkdownContent>{form.instructions_md}</MarkdownContent>
              ) : (
                <p className="text-secondary mb-0">Nothing to preview yet.</p>
              )}
            </div>
          )}

          <div className="row g-3">
            <div className="col-lg-6">
              <div className="mb-3">
                <label htmlFor="starter_code" className="form-label">
                  Starter code (visible to learners)
                </label>
                <textarea
                  id="starter_code"
                  rows={10}
                  disabled={readOnly}
                  className={`form-control ex-code-textarea${
                    exErrors.starter_code ? ' is-invalid' : ''
                  }`}
                  value={form.starter_code}
                  onChange={(e) => setForm((c) => ({ ...c, starter_code: e.target.value }))}
                />
                {exErrors.starter_code && (
                  <div className="invalid-feedback">{exErrors.starter_code}</div>
                )}
              </div>
            </div>

            <div className="col-lg-6">
              <div className="mb-3">
                <label htmlFor="reference_solution" className="form-label">
                  Reference solution (private — never sent to learners)
                </label>
                <textarea
                  id="reference_solution"
                  rows={10}
                  disabled={readOnly}
                  className={`form-control ex-code-textarea${
                    exErrors.reference_solution ? ' is-invalid' : ''
                  }`}
                  value={form.reference_solution}
                  onChange={(e) =>
                    setForm((c) => ({ ...c, reference_solution: e.target.value }))
                  }
                />
                {exErrors.reference_solution && (
                  <div className="invalid-feedback">{exErrors.reference_solution}</div>
                )}
              </div>
            </div>
          </div>

          {!readOnly && (
            <button type="submit" className="btn btn-primary" disabled={savingEx}>
              {savingEx ? 'Saving…' : 'Save exercise'}
            </button>
          )}
        </form>
      </section>

      {/* Section 3: AI test-case generation */}
      {!readOnly && (
        <section className="panel mb-4">
          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
              <p className="tech-label mb-1">03 // AI ASSISTANT</p>
              <h2 className="h5 mb-0">Generate test cases with AI</h2>
            </div>
            <span className="tag tag--lime">SANDBOX-VERIFIED OUTPUTS</span>
          </div>

          <p className="small text-secondary mb-3">
            The AI proposes diverse <code>stdin</code> inputs only (typical, boundary, edge, and
            tricky). Judge0 runs your saved reference solution to fill in exact expected outputs,
            and every new test is saved as a <strong>draft</strong> until you approve it.
          </p>

          {!checklist.has_reference_solution && (
            <div className="alert alert-info mb-3">
              Save a working reference solution in Section 02 before generating AI tests.
            </div>
          )}

          {aiBanner.text && (
            <div
              className={`alert ${aiBanner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
              role="alert"
            >
              {aiBanner.text}
            </div>
          )}

          <form onSubmit={handleGenerateAiTests}>
            <div className="row g-3 align-items-start">
              <div className="col-md-3">
                <FormField
                  id="ai_count"
                  label="Tests to propose"
                  type="number"
                  required
                  min={1}
                  max={15}
                  hint="1 to 15 inputs"
                  value={aiForm.count}
                  onChange={(e) => setAiForm((c) => ({ ...c, count: e.target.value }))}
                  error={aiErrors.count}
                />
              </div>

              <div className="col-md-6">
                <FormField
                  id="ai_io_notes"
                  label="Input/output constraints (optional)"
                  maxLength={1000}
                  placeholder="e.g. One integer 0 to 1000 per line; negative inputs not allowed"
                  value={aiForm.io_notes}
                  onChange={(e) => setAiForm((c) => ({ ...c, io_notes: e.target.value }))}
                  error={aiErrors.io_notes}
                />
              </div>

              <div className="col-md-3 d-flex align-items-end" style={{ paddingTop: '1.75rem' }}>
                <button
                  type="submit"
                  className="btn btn-success w-100"
                  disabled={generatingAi || validating || publishing || !checklist.has_reference_solution}
                >
                  {generatingAi ? 'Generating…' : 'Generate tests'}
                </button>
              </div>
            </div>
          </form>

          {aiReport && (aiReport.skipped_duplicates > 0 || aiReport.discarded.length > 0 || aiReport.compile_output) && (
            <div className="mt-3 pt-3 border-top">
              <div className="d-flex flex-wrap gap-2 mb-2">
                <span className="tag tag--lime">{aiReport.created_count} SAVED AS DRAFT</span>
                {aiReport.skipped_duplicates > 0 && (
                  <span className="tag">{aiReport.skipped_duplicates} DUPLICATE(S) SKIPPED</span>
                )}
                {aiReport.discarded.length > 0 && (
                  <span className="tag tag--danger">
                    {aiReport.discarded.length} DISCARDED BY JUDGE0
                  </span>
                )}
              </div>

              {aiReport.compile_output && (
                <pre className="result-pre result-pre--error mb-2">
                  <code>{aiReport.compile_output}</code>
                </pre>
              )}

              {aiReport.discarded.length > 0 && (
                <details>
                  <summary className="small fw-bold" style={{ cursor: 'pointer' }}>
                    View discarded inputs ({aiReport.discarded.length})
                  </summary>
                  <ul className="history mt-2">
                    {aiReport.discarded.map((item, idx) => (
                      <li key={idx}>
                        <span className="tag tag--danger">{item.reason}</span>
                        <span className="tag">{item.category}</span>
                        <code className="grow">{item.stdin === '' ? '(empty)' : item.stdin}</code>
                      </li>
                    ))}
                  </ul>
                </details>
              )}
            </div>
          )}
        </section>
      )}

      {/* Section 4: Add / edit manual test case */}
      {!readOnly && (
        <section id="test-editor" className="panel mb-4">
          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
              <p className="tech-label mb-1">
                {editingTestId === null ? '04 // ADD TEST CASE' : `04 // EDIT TEST #${editingTestId}`}
              </p>
              <h2 className="h5 mb-0">
                {editingTestId === null ? 'Add manual test case' : 'Edit test case'}
              </h2>
            </div>
            {editingTestId !== null && (
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                onClick={resetTestForm}
              >
                Cancel edit
              </button>
            )}
          </div>

          {testBanner.text && (
            <div
              className={`alert ${testBanner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
              role="alert"
            >
              {testBanner.text}
            </div>
          )}

          <form onSubmit={handleTestSubmit}>
            <div className="row g-3">
              <div className="col-md-6">
                <div className="mb-3">
                  <label htmlFor="t_stdin" className="form-label">
                    Input (stdin)
                  </label>
                  <textarea
                    id="t_stdin"
                    rows={3}
                    className={`form-control qb-code-input${
                      testErrors.stdin ? ' is-invalid' : ''
                    }`}
                    placeholder="Leave empty if the program reads no input"
                    value={testForm.stdin}
                    onChange={(e) => setTestForm((c) => ({ ...c, stdin: e.target.value }))}
                  />
                  {testErrors.stdin && <div className="invalid-feedback">{testErrors.stdin}</div>}
                </div>
              </div>

              <div className="col-md-6">
                <div className="mb-3">
                  <label htmlFor="t_expected" className="form-label">
                    Expected output (stdout)
                  </label>
                  <textarea
                    id="t_expected"
                    rows={3}
                    className={`form-control qb-code-input${
                      testErrors.expected_stdout ? ' is-invalid' : ''
                    }`}
                    placeholder="Exact output expected from the program"
                    value={testForm.expected_stdout}
                    onChange={(e) =>
                      setTestForm((c) => ({ ...c, expected_stdout: e.target.value }))
                    }
                  />
                  {testErrors.expected_stdout && (
                    <div className="invalid-feedback">{testErrors.expected_stdout}</div>
                  )}
                </div>
              </div>

              <div className="col-md-3">
                <div className="mb-3">
                  <label htmlFor="t_compare" className="form-label">
                    Compare mode
                  </label>
                  <select
                    id="t_compare"
                    className={`form-select${testErrors.compare_mode ? ' is-invalid' : ''}`}
                    value={testForm.compare_mode}
                    onChange={(e) => setTestForm((c) => ({ ...c, compare_mode: e.target.value }))}
                  >
                    <option value="trim">trim (default)</option>
                    <option value="exact">exact</option>
                    <option value="tokens">tokens</option>
                    <option value="float_tol">float_tol</option>
                  </select>
                  {testErrors.compare_mode && (
                    <div className="invalid-feedback">{testErrors.compare_mode}</div>
                  )}
                </div>
              </div>

              <div className="col-md-3">
                <div className="mb-3">
                  <label htmlFor="t_category" className="form-label">
                    Category
                  </label>
                  <select
                    id="t_category"
                    className={`form-select${testErrors.category ? ' is-invalid' : ''}`}
                    value={testForm.category}
                    onChange={(e) => setTestForm((c) => ({ ...c, category: e.target.value }))}
                  >
                    <option value="">None</option>
                    <option value="typical">typical</option>
                    <option value="boundary">boundary</option>
                    <option value="edge">edge</option>
                    <option value="tricky">tricky</option>
                  </select>
                  {testErrors.category && (
                    <div className="invalid-feedback">{testErrors.category}</div>
                  )}
                </div>
              </div>

              <div className="col-md-2">
                <div className="mb-3">
                  <label htmlFor="t_status" className="form-label">
                    Status
                  </label>
                  <select
                    id="t_status"
                    className={`form-select${testErrors.status ? ' is-invalid' : ''}`}
                    value={testForm.status}
                    onChange={(e) => setTestForm((c) => ({ ...c, status: e.target.value }))}
                  >
                    <option value="approved">approved</option>
                    <option value="draft">draft</option>
                  </select>
                  {testErrors.status && <div className="invalid-feedback">{testErrors.status}</div>}
                </div>
              </div>

              <div className="col-md-2">
                <FormField
                  id="t_weight"
                  label="Weight"
                  type="number"
                  required
                  min={1}
                  max={100}
                  value={testForm.weight}
                  onChange={(e) => setTestForm((c) => ({ ...c, weight: e.target.value }))}
                  error={testErrors.weight}
                />
              </div>

              <div className="col-md-2">
                <FormField
                  id="t_order"
                  label="Order #"
                  type="number"
                  min={1}
                  max={9999}
                  hint="Blank = end"
                  value={testForm.order_no}
                  onChange={(e) => setTestForm((c) => ({ ...c, order_no: e.target.value }))}
                  error={testErrors.order_no}
                />
              </div>

              <div className="col-12">
                <label className="check-row mb-3">
                  <input
                    type="checkbox"
                    checked={testForm.is_hidden}
                    onChange={(e) => setTestForm((c) => ({ ...c, is_hidden: e.target.checked }))}
                  />
                  <span>
                    <strong>Hidden test case</strong>
                    <span className="d-block small text-secondary">
                      Hidden tests are run during Submit only. Learners never see their input or
                      expected output.
                    </span>
                  </span>
                </label>
              </div>
            </div>

            <button type="submit" className="btn btn-primary" disabled={savingTest}>
              {savingTest
                ? 'Saving…'
                : editingTestId === null
                  ? 'Add test case'
                  : 'Save test case'}
            </button>
          </form>
        </section>
      )}

      {/* Section 5: Test-case table */}
      <section className="panel">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <p className="tech-label mb-0">
            05 // TEST CASES ({tests.length}) — {checklist.approved_count} APPROVED,{' '}
            {checklist.draft_count} DRAFT
          </p>

          {!readOnly && checklist.draft_count > 0 && (
            <button
              type="button"
              className="btn btn-primary btn-sm"
              disabled={approvingAll || busyTestId !== null}
              onClick={handleApproveAllDrafts}
            >
              {approvingAll ? 'Approving…' : `Approve all drafts (${checklist.draft_count})`}
            </button>
          )}
        </div>

        {tests.length === 0 ? (
          <p className="text-secondary mb-0">
            No test cases yet. Generate tests with AI above or add at least 3 approved manual tests
            before publishing.
          </p>
        ) : (
          <div className="table-responsive">
            <table className="table align-middle admin-table mb-0">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Input (stdin)</th>
                  <th>Expected output</th>
                  <th>Flags</th>
                  {!readOnly && <th>Actions</th>}
                </tr>
              </thead>
              <tbody>
                {tests.map((test) => (
                  <tr key={test.id}>
                    <td className="text-nowrap fw-bold">{test.order_no}</td>
                    <td>
                      <pre className="ex-io-cell mb-0">
                        <code>{test.stdin === '' ? '(empty)' : test.stdin}</code>
                      </pre>
                    </td>
                    <td>
                      <pre className="ex-io-cell mb-0">
                        <code>{test.expected_stdout === '' ? '(empty)' : test.expected_stdout}</code>
                      </pre>
                    </td>
                    <td>
                      <div className="d-flex flex-wrap gap-1">
                        <span
                          className={test.status === 'approved' ? 'tag tag--lime' : 'tag tag--dark'}
                        >
                          {test.status}
                        </span>
                        <span className="tag">{test.is_hidden ? 'hidden' : 'visible'}</span>
                        {test.category && <span className="tag">{test.category}</span>}
                        <span className="tag">{test.compare_mode}</span>
                        {test.source === 'ai_suggested' && <span className="tag">AI</span>}
                      </div>
                      {aiReasonsById[test.id] && (
                        <div className="small text-secondary mt-1">{aiReasonsById[test.id]}</div>
                      )}
                    </td>
                    {!readOnly && (
                      <td className="text-nowrap">
                        <div className="d-flex flex-wrap gap-2">
                          <button
                            type="button"
                            className="btn btn-outline-primary btn-sm"
                            disabled={busyTestId === test.id || approvingAll}
                            onClick={() => handleToggleTestStatus(test)}
                          >
                            {test.status === 'approved' ? 'Draft' : 'Approve'}
                          </button>
                          <button
                            type="button"
                            className="btn btn-outline-primary btn-sm"
                            disabled={busyTestId === test.id || approvingAll}
                            onClick={() => startEditTest(test)}
                          >
                            Edit
                          </button>
                          <button
                            type="button"
                            className="btn btn-outline-danger btn-sm"
                            disabled={busyTestId === test.id || approvingAll}
                            onClick={() => handleDeleteTest(test)}
                          >
                            Delete
                          </button>
                        </div>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </>
  )
}