import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  createInstructorPath,
  deleteInstructorPath,
  listInstructorPaths,
  updateInstructorPath,
} from '../../api/instructor.js'
import FormField from '../../components/FormField.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'

const EMPTY_FORM = {
  course_id: '',
  title: '',
  description: '',
  difficulty_level: 'beginner',
  order_no: '',
  is_published: false,
}

export default function InstructorPathsPage() {
  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  const [editingId, setEditingId] = useState(null)
  const [form, setForm] = useState(EMPTY_FORM)
  const [errors, setErrors] = useState({})
  const [banner, setBanner] = useState({ type: '', text: '' })
  const [saving, setSaving] = useState(false)
  const [busyId, setBusyId] = useState(null)

  useEffect(() => {
    let cancelled = false
    setState((prev) => ({ ...prev, status: 'loading', error: '' }))

    listInstructorPaths()
      .then((data) => {
        if (cancelled) return
        setState({ status: 'ok', data, error: '' })
        if (data.courses.length > 0) {
          setForm((prev) =>
            prev.course_id ? prev : { ...prev, course_id: String(data.courses[0].id) }
          )
        }
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [reloadKey])

  function resetForm() {
    const defaultCourseId = state.data?.courses?.[0]?.id ? String(state.data.courses[0].id) : ''
    setEditingId(null)
    setForm({ ...EMPTY_FORM, course_id: defaultCourseId })
    setErrors({})
  }

  function startEdit(path) {
    setEditingId(path.id)
    setForm({
      course_id: String(path.course_id),
      title: path.title,
      description: path.description || '',
      difficulty_level: path.difficulty_level,
      order_no: String(path.order_no),
      is_published: path.is_published,
    })
    setErrors({})
    setBanner({ type: '', text: '' })
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  async function handleSubmit(event) {
    event.preventDefault()
    setSaving(true)
    setErrors({})
    setBanner({ type: '', text: '' })

    const payload = {
      title: form.title,
      description: form.description,
      difficulty_level: form.difficulty_level,
      is_published: form.is_published,
    }
    if (form.order_no !== '') payload.order_no = form.order_no
    if (editingId === null && form.course_id !== '') payload.course_id = form.course_id

    try {
      if (editingId === null) {
        const res = await createInstructorPath(payload)
        setState((prev) => ({
          ...prev,
          data: { ...prev.data, paths: [...prev.data.paths, res.path] },
        }))
        resetForm()
        setBanner({ type: 'ok', text: `Created path "${res.path.title}".` })
      } else {
        const res = await updateInstructorPath(editingId, payload)
        setState((prev) => ({
          ...prev,
          data: {
            ...prev.data,
            paths: prev.data.paths.map((p) => (p.id === editingId ? res.path : p)),
          },
        }))
        resetForm()
        setBanner({ type: 'ok', text: `Updated path "${res.path.title}".` })
      }
    } catch (err) {
      setErrors(err.fields || {})
      if (!err.fields) setBanner({ type: 'error', text: err.message })
    } finally {
      setSaving(false)
    }
  }

  async function handleTogglePublish(path) {
    setBusyId(path.id)
    setBanner({ type: '', text: '' })
    try {
      const res = await updateInstructorPath(path.id, { is_published: !path.is_published })
      setState((prev) => ({
        ...prev,
        data: {
          ...prev.data,
          paths: prev.data.paths.map((p) => (p.id === path.id ? res.path : p)),
        },
      }))
      setBanner({
        type: 'ok',
        text: res.path.is_published
          ? `Published "${res.path.title}". Learners can now see it.`
          : `Unpublished "${res.path.title}".`,
      })
    } catch (err) {
      setBanner({ type: 'error', text: err.message })
    } finally {
      setBusyId(null)
    }
  }

  async function handleDelete(path) {
    const ok = window.confirm(
      `Delete learning path "${path.title}"?\nThis will permanently delete all ${path.lesson_count} lesson(s) inside it.`
    )
    if (!ok) return

    setBusyId(path.id)
    setBanner({ type: '', text: '' })
    try {
      await deleteInstructorPath(path.id)
      setState((prev) => ({
        ...prev,
        data: { ...prev.data, paths: prev.data.paths.filter((p) => p.id !== path.id) },
      }))
      if (editingId === path.id) resetForm()
      setBanner({ type: 'ok', text: `Deleted "${path.title}".` })
    } catch (err) {
      setBanner({ type: 'error', text: err.message })
    } finally {
      setBusyId(null)
    }
  }

  const header = (
    <div className="page-head">
      <div>
        <p className="tech-label mb-1">02 // INSTRUCTOR STUDIO — CONTENT</p>
        <h1>Learning paths</h1>
      </div>
      <span className="tag tag--lime">CURRICULUM</span>
    </div>
  )

  if (state.status === 'loading') {
    return (
      <>
        {header}
        <PageSpinner />
      </>
    )
  }

  if (state.status === 'error') {
    return (
      <>
        {header}
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load learning paths: {state.error}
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

  const { paths, courses } = state.data

  return (
    <>
      {header}

      <section className="panel mb-4">
        <div className="d-flex justify-content-between align-items-center mb-3">
          <div>
            <p className="tech-label mb-1">
              {editingId === null ? 'NEW LEARNING PATH' : `EDITING PATH #${editingId}`}
            </p>
            <h2 className="h5 mb-0">
              {editingId === null ? 'Create a learning path' : 'Edit learning path'}
            </h2>
          </div>
          {editingId !== null && (
            <button type="button" className="btn btn-outline-primary btn-sm" onClick={resetForm}>
              Cancel edit
            </button>
          )}
        </div>

        {banner.text && (
          <div
            className={`alert ${banner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
            role="alert"
          >
            {banner.text}
          </div>
        )}

        <form onSubmit={handleSubmit}>
          <div className="row g-3">
            {editingId === null && courses.length > 0 && (
              <div className="col-md-4">
                <div className="mb-3">
                  <label htmlFor="course_id" className="form-label">
                    Course
                  </label>
                  <select
                    id="course_id"
                    className={`form-select${errors.course_id ? ' is-invalid' : ''}`}
                    value={form.course_id}
                    onChange={(e) => setForm((c) => ({ ...c, course_id: e.target.value }))}
                  >
                    {courses.map((course) => (
                      <option key={course.id} value={course.id}>
                        {course.title} ({course.language_name})
                      </option>
                    ))}
                  </select>
                  {errors.course_id && <div className="invalid-feedback">{errors.course_id}</div>}
                </div>
              </div>
            )}

            <div className={editingId === null && courses.length > 0 ? 'col-md-8' : 'col-12'}>
              <FormField
                id="title"
                label="Path title"
                required
                minLength={3}
                maxLength={200}
                placeholder="e.g. Java Intermediate"
                value={form.title}
                onChange={(e) => setForm((c) => ({ ...c, title: e.target.value }))}
                error={errors.title}
              />
            </div>

            <div className="col-12">
              <div className="mb-3">
                <label htmlFor="description" className="form-label">
                  Description
                </label>
                <textarea
                  id="description"
                  rows={2}
                  maxLength={1000}
                  className={`form-control${errors.description ? ' is-invalid' : ''}`}
                  placeholder="Short summary shown to learners on the path card."
                  value={form.description}
                  onChange={(e) => setForm((c) => ({ ...c, description: e.target.value }))}
                />
                {errors.description && (
                  <div className="invalid-feedback">{errors.description}</div>
                )}
              </div>
            </div>

            <div className="col-md-4">
              <div className="mb-3">
                <label htmlFor="difficulty_level" className="form-label">
                  Difficulty
                </label>
                <select
                  id="difficulty_level"
                  className={`form-select${errors.difficulty_level ? ' is-invalid' : ''}`}
                  value={form.difficulty_level}
                  onChange={(e) => setForm((c) => ({ ...c, difficulty_level: e.target.value }))}
                >
                  <option value="beginner">Beginner</option>
                  <option value="intermediate">Intermediate</option>
                  <option value="advanced">Advanced</option>
                </select>
                {errors.difficulty_level && (
                  <div className="invalid-feedback">{errors.difficulty_level}</div>
                )}
              </div>
            </div>

            <div className="col-md-4">
              <FormField
                id="order_no"
                label="Order number"
                type="number"
                min={1}
                max={9999}
                hint="Leave blank to add at the end."
                value={form.order_no}
                onChange={(e) => setForm((c) => ({ ...c, order_no: e.target.value }))}
                error={errors.order_no}
              />
            </div>

            <div className="col-md-4 d-flex align-items-center">
              <label className="check-row w-100 mb-3">
                <input
                  type="checkbox"
                  checked={form.is_published}
                  onChange={(e) => setForm((c) => ({ ...c, is_published: e.target.checked }))}
                />
                <span>
                  <strong>Published</strong>
                  <span className="d-block small text-secondary">Visible to learners</span>
                </span>
              </label>
            </div>
          </div>

          <button type="submit" className="btn btn-primary" disabled={saving}>
            {saving ? 'Saving…' : editingId === null ? 'Create path' : 'Save path'}
          </button>
        </form>
      </section>

      <section className="panel">
        <p className="tech-label mb-3">ALL LEARNING PATHS ({paths.length})</p>

        {paths.length === 0 ? (
          <p className="text-secondary mb-0">No learning paths exist yet. Create one above.</p>
        ) : (
          <div className="table-responsive">
            <table className="table align-middle admin-table mb-0">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Path</th>
                  <th>Status</th>
                  <th>Lessons</th>
                  <th>Author</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {paths.map((path) => (
                  <tr key={path.id}>
                    <td className="text-nowrap fw-bold">{path.order_no}</td>
                    <td>
                      <div className="fw-bold">{path.title}</div>
                      {path.description && (
                        <div className="small text-secondary">{path.description}</div>
                      )}
                      <span className="tag mt-1">{path.difficulty_level}</span>
                    </td>
                    <td className="text-nowrap">
                      <span className={path.is_published ? 'tag tag--lime' : 'tag tag--dark'}>
                        {path.is_published ? 'Published' : 'Draft'}
                      </span>
                    </td>
                    <td className="text-nowrap small">
                      <strong>{path.published_lesson_count}</strong> / {path.lesson_count} live
                    </td>
                    <td className="text-nowrap small">
                      {path.author_name}
                      {path.can_edit && <span className="tag tag--lime ms-2">EDITABLE</span>}
                    </td>
                    <td className="text-nowrap">
                      <div className="d-flex flex-wrap gap-2">
                        <Link
                          className="btn btn-primary btn-sm"
                          to={`/instructor/paths/${path.id}/lessons`}
                        >
                          Lessons →
                        </Link>
                        {path.can_edit && (
                          <>
                            <button
                              type="button"
                              className="btn btn-outline-primary btn-sm"
                              disabled={busyId === path.id}
                              onClick={() => handleTogglePublish(path)}
                            >
                              {path.is_published ? 'Unpublish' : 'Publish'}
                            </button>
                            <button
                              type="button"
                              className="btn btn-outline-primary btn-sm"
                              disabled={busyId === path.id}
                              onClick={() => startEdit(path)}
                            >
                              Edit
                            </button>
                            <button
                              type="button"
                              className="btn btn-outline-danger btn-sm"
                              disabled={busyId === path.id}
                              onClick={() => handleDelete(path)}
                            >
                              Delete
                            </button>
                          </>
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