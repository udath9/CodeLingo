import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import {
  createInstructorExercise,
  deleteInstructorExercise,
  listInstructorLessonExercises,
} from '../../api/instructor.js'
import FormField from '../../components/FormField.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'

const DEFAULT_STARTER_JAVA = `import java.util.Scanner;

public class Main {
    public static void main(String[] args) {
        Scanner in = new Scanner(System.in);
        // Write your solution here
    }
}`

const DEFAULT_INSTRUCTIONS = `Describe the task clearly.

## Input
Explain what the program reads from \`System.in\`.

## Output
Explain the exact output to print.`

export default function InstructorExercisesPage() {
  const { lessonId } = useParams()
  const navigate = useNavigate()
  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  const [form, setForm] = useState({
    title: '',
    language_id: '',
    difficulty: 'easy',
    xp_reward: '25',
    time_limit_ms: '5000',
    memory_limit_kb: '262144',
    instructions_md: DEFAULT_INSTRUCTIONS,
    starter_code: DEFAULT_STARTER_JAVA,
    reference_solution: '',
  })
  const [errors, setErrors] = useState({})
  const [banner, setBanner] = useState({ type: '', text: '' })
  const [creating, setCreating] = useState(false)
  const [deletingId, setDeletingId] = useState(null)

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading', data: null, error: '' })

    listInstructorLessonExercises(lessonId)
      .then((data) => {
        if (cancelled) return
        setState({ status: 'ok', data, error: '' })
        if (data.languages.length > 0) {
          setForm((prev) =>
            prev.language_id ? prev : { ...prev, language_id: String(data.languages[0].id) }
          )
        }
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [lessonId, reloadKey])

  async function handleCreate(event) {
    event.preventDefault()
    if (!state.data?.lesson.can_edit) return

    setCreating(true)
    setErrors({})
    setBanner({ type: '', text: '' })

    try {
      const payload = {
        lesson_id: state.data.lesson.id,
        title: form.title,
        instructions_md: form.instructions_md,
        starter_code: form.starter_code,
        reference_solution: form.reference_solution,
        difficulty: form.difficulty,
        xp_reward: form.xp_reward,
        time_limit_ms: form.time_limit_ms,
        memory_limit_kb: form.memory_limit_kb,
      }
      if (form.language_id !== '') payload.language_id = form.language_id

      const res = await createInstructorExercise(payload)
      navigate(`/instructor/exercises/${res.exercise.id}/edit`)
    } catch (err) {
      setErrors(err.fields || {})
      if (!err.fields) setBanner({ type: 'error', text: err.message })
    } finally {
      setCreating(false)
    }
  }

  async function handleDelete(exercise) {
    const ok = window.confirm(
      `Delete exercise "${exercise.title}" and all ${exercise.total_tests} test case(s)?`
    )
    if (!ok) return

    setDeletingId(exercise.id)
    setBanner({ type: '', text: '' })
    try {
      await deleteInstructorExercise(exercise.id)
      setState((prev) => ({
        ...prev,
        data: {
          ...prev.data,
          exercises: prev.data.exercises.filter((e) => e.id !== exercise.id),
        },
      }))
      setBanner({ type: 'ok', text: `Deleted "${exercise.title}".` })
    } catch (err) {
      setBanner({ type: 'error', text: err.message })
    } finally {
      setDeletingId(null)
    }
  }

  if (state.status === 'loading') return <PageSpinner />

  if (state.status === 'error') {
    return (
      <>
        <Link to="/instructor/paths" className="btn btn-link px-0 mb-2">
          ← Back to learning paths
        </Link>
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load coding exercises: {state.error}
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

  const { lesson, exercises, languages } = state.data
  const readOnly = !lesson.can_edit

  return (
    <>
      <div className="d-flex flex-wrap gap-3 mb-2">
        <Link to={`/instructor/paths/${lesson.path_id}/lessons`} className="btn btn-link px-0">
          ← Back to lessons
        </Link>
        <Link to={`/instructor/lessons/${lesson.id}/edit`} className="btn btn-link px-0">
          Edit lesson Markdown
        </Link>
        <Link to={`/instructor/lessons/${lesson.id}/quiz`} className="btn btn-link px-0">
          Quiz builder
        </Link>
      </div>

      <div className="page-head">
        <div>
          <p className="tech-label mb-1">
            LESSON #{lesson.id} // CODING EXERCISES — AUTHOR: {lesson.author_name}
          </p>
          <h1>{lesson.title}</h1>
        </div>
        <span className="tag tag--lime">{exercises.length} EXERCISE(S)</span>
      </div>

      {readOnly && (
        <div className="alert alert-info" role="status">
          Read-only view: this lesson was created by <strong>{lesson.author_name}</strong>.
          Instructors can only add or edit exercises on lessons they created.
        </div>
      )}

      {banner.text && (
        <div
          className={`alert ${banner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
          role="alert"
        >
          {banner.text}
        </div>
      )}

      {!readOnly && (
        <section className="panel mb-4">
          <p className="tech-label mb-1">NEW DRAFT EXERCISE</p>
          <h2 className="h5 mb-3">Create coding exercise</h2>

          <form onSubmit={handleCreate}>
            <div className="row g-3">
              <div className="col-md-6">
                <FormField
                  id="ex_title"
                  label="Exercise title"
                  required
                  minLength={3}
                  maxLength={200}
                  placeholder="e.g. Sum of even numbers"
                  value={form.title}
                  onChange={(e) => setForm((c) => ({ ...c, title: e.target.value }))}
                  error={errors.title}
                />
              </div>

              <div className="col-md-3">
                <div className="mb-3">
                  <label htmlFor="ex_language" className="form-label">
                    Language
                  </label>
                  <select
                    id="ex_language"
                    className={`form-select${errors.language_id ? ' is-invalid' : ''}`}
                    value={form.language_id}
                    onChange={(e) => setForm((c) => ({ ...c, language_id: e.target.value }))}
                  >
                    {languages.map((lang) => (
                      <option key={lang.id} value={lang.id}>
                        {lang.name}
                      </option>
                    ))}
                  </select>
                  {errors.language_id && (
                    <div className="invalid-feedback">{errors.language_id}</div>
                  )}
                </div>
              </div>

              <div className="col-md-3">
                <div className="mb-3">
                  <label htmlFor="ex_difficulty" className="form-label">
                    Difficulty
                  </label>
                  <select
                    id="ex_difficulty"
                    className={`form-select${errors.difficulty ? ' is-invalid' : ''}`}
                    value={form.difficulty}
                    onChange={(e) => setForm((c) => ({ ...c, difficulty: e.target.value }))}
                  >
                    <option value="easy">Easy</option>
                    <option value="medium">Medium</option>
                    <option value="hard">Hard</option>
                  </select>
                  {errors.difficulty && (
                    <div className="invalid-feedback">{errors.difficulty}</div>
                  )}
                </div>
              </div>

              <div className="col-md-4">
                <FormField
                  id="ex_xp"
                  label="XP reward"
                  type="number"
                  required
                  min={0}
                  max={500}
                  value={form.xp_reward}
                  onChange={(e) => setForm((c) => ({ ...c, xp_reward: e.target.value }))}
                  error={errors.xp_reward}
                />
              </div>

              <div className="col-md-4">
                <FormField
                  id="ex_time"
                  label="Time limit (ms)"
                  type="number"
                  required
                  min={500}
                  max={15000}
                  value={form.time_limit_ms}
                  onChange={(e) => setForm((c) => ({ ...c, time_limit_ms: e.target.value }))}
                  error={errors.time_limit_ms}
                />
              </div>

              <div className="col-md-4">
                <FormField
                  id="ex_mem"
                  label="Memory limit (KB)"
                  type="number"
                  required
                  min={32768}
                  max={524288}
                  value={form.memory_limit_kb}
                  onChange={(e) => setForm((c) => ({ ...c, memory_limit_kb: e.target.value }))}
                  error={errors.memory_limit_kb}
                />
              </div>

              <div className="col-12">
                <div className="mb-3">
                  <label htmlFor="ex_instructions" className="form-label">
                    Instructions (Markdown)
                  </label>
                  <textarea
                    id="ex_instructions"
                    rows={5}
                    required
                    minLength={10}
                    className={`form-control qb-code-input${
                      errors.instructions_md ? ' is-invalid' : ''
                    }`}
                    value={form.instructions_md}
                    onChange={(e) => setForm((c) => ({ ...c, instructions_md: e.target.value }))}
                  />
                  {errors.instructions_md && (
                    <div className="invalid-feedback">{errors.instructions_md}</div>
                  )}
                </div>
              </div>

              <div className="col-lg-6">
                <div className="mb-3">
                  <label htmlFor="ex_starter" className="form-label">
                    Starter code (shown to learners)
                  </label>
                  <textarea
                    id="ex_starter"
                    rows={7}
                    className={`form-control qb-code-input${
                      errors.starter_code ? ' is-invalid' : ''
                    }`}
                    value={form.starter_code}
                    onChange={(e) => setForm((c) => ({ ...c, starter_code: e.target.value }))}
                  />
                  {errors.starter_code && (
                    <div className="invalid-feedback">{errors.starter_code}</div>
                  )}
                </div>
              </div>

              <div className="col-lg-6">
                <div className="mb-3">
                  <label htmlFor="ex_reference" className="form-label">
                    Reference solution (private — optional now, required to publish)
                  </label>
                  <textarea
                    id="ex_reference"
                    rows={7}
                    className={`form-control qb-code-input${
                      errors.reference_solution ? ' is-invalid' : ''
                    }`}
                    placeholder="Paste a working Java solution with class Main…"
                    value={form.reference_solution}
                    onChange={(e) =>
                      setForm((c) => ({ ...c, reference_solution: e.target.value }))
                    }
                  />
                  {errors.reference_solution && (
                    <div className="invalid-feedback">{errors.reference_solution}</div>
                  )}
                </div>
              </div>
            </div>

            <p className="form-text mb-3">
              New exercises start as drafts. After creating, add test cases, run validation in
              Judge0, and publish.
            </p>

            <button type="submit" className="btn btn-primary" disabled={creating}>
              {creating ? 'Creating…' : 'Create draft & manage tests →'}
            </button>
          </form>
        </section>
      )}

      <section className="panel">
        <p className="tech-label mb-3">EXERCISES IN THIS LESSON ({exercises.length})</p>

        {exercises.length === 0 ? (
          <p className="text-secondary mb-0">No coding exercises exist for this lesson yet.</p>
        ) : (
          <div className="table-responsive">
            <table className="table align-middle admin-table mb-0">
              <thead>
                <tr>
                  <th>Exercise</th>
                  <th>Status</th>
                  <th>Tests</th>
                  <th>Author</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {exercises.map((ex) => (
                  <tr key={ex.id}>
                    <td>
                      <div className="fw-bold">{ex.title}</div>
                      <div className="d-flex flex-wrap gap-1 mt-1">
                        <span className="tag">{ex.language_name}</span>
                        <span className="tag">{ex.difficulty}</span>
                        <span className="tag">+{ex.xp_reward} XP</span>
                      </div>
                    </td>
                    <td className="text-nowrap">
                      <span className={ex.is_published ? 'tag tag--lime' : 'tag tag--dark'}>
                        {ex.is_published ? 'Published' : 'Draft'}
                      </span>
                    </td>
                    <td className="text-nowrap small">
                      <div>
                        <strong>{ex.approved_tests}</strong> approved ({ex.hidden_approved_tests}{' '}
                        hidden)
                      </div>
                      {ex.draft_tests > 0 && (
                        <div className="text-secondary">{ex.draft_tests} draft</div>
                      )}
                    </td>
                    <td className="text-nowrap small">{ex.author_name}</td>
                    <td className="text-nowrap">
                      <div className="d-flex flex-wrap gap-2">
                        <Link
                          className="btn btn-primary btn-sm"
                          to={`/instructor/exercises/${ex.id}/edit`}
                        >
                          {ex.can_edit ? 'Edit & tests' : 'View'}
                        </Link>
                        {ex.can_edit && (
                          <button
                            type="button"
                            className="btn btn-outline-danger btn-sm"
                            disabled={deletingId === ex.id}
                            onClick={() => handleDelete(ex)}
                          >
                            {deletingId === ex.id ? '…' : 'Delete'}
                          </button>
                        )}
                      </div>
                    </td>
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