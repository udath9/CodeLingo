import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import {
  deleteInstructorLesson,
  listInstructorPathLessons,
  updateInstructorLesson,
} from '../../api/instructor.js'
import PageSpinner from '../../components/PageSpinner.jsx'

export default function InstructorLessonsPage() {
  const { pathId } = useParams()
  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })
  const [busyId, setBusyId] = useState(null)
  const [banner, setBanner] = useState({ type: '', text: '' })

  useEffect(() => {
    let cancelled = false
    setState({ status: 'loading', data: null, error: '' })

    listInstructorPathLessons(pathId)
      .then((data) => {
        if (!cancelled) setState({ status: 'ok', data, error: '' })
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [pathId, reloadKey])

  async function handleTogglePublish(lesson) {
    setBusyId(lesson.id)
    setBanner({ type: '', text: '' })
    try {
      const res = await updateInstructorLesson(lesson.id, { is_published: !lesson.is_published })
      setState((prev) => ({
        ...prev,
        data: {
          ...prev.data,
          lessons: prev.data.lessons.map((l) =>
            l.id === lesson.id ? { ...l, is_published: res.lesson.is_published } : l
          ),
        },
      }))
      setBanner({
        type: 'ok',
        text: res.lesson.is_published
          ? `Published "${lesson.title}".`
          : `Unpublished "${lesson.title}".`,
      })
    } catch (err) {
      setBanner({ type: 'error', text: err.message })
    } finally {
      setBusyId(null)
    }
  }

  async function handleDelete(lesson) {
    const ok = window.confirm(
      `Delete lesson "${lesson.title}"?\nIts quiz and coding exercises will also be removed.`
    )
    if (!ok) return

    setBusyId(lesson.id)
    setBanner({ type: '', text: '' })
    try {
      await deleteInstructorLesson(lesson.id)
      setState((prev) => ({
        ...prev,
        data: {
          ...prev.data,
          lessons: prev.data.lessons.filter((l) => l.id !== lesson.id),
        },
      }))
      setBanner({ type: 'ok', text: `Deleted "${lesson.title}".` })
    } catch (err) {
      setBanner({ type: 'error', text: err.message })
    } finally {
      setBusyId(null)
    }
  }

  const backLink = (
    <Link to="/instructor/paths" className="btn btn-link px-0 mb-2">
      ← Back to learning paths
    </Link>
  )

  if (state.status === 'loading') {
    return (
      <>
        {backLink}
        <PageSpinner />
      </>
    )
  }

  if (state.status === 'error') {
    return (
      <>
        {backLink}
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load lessons: {state.error}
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

  const { path, lessons } = state.data

  return (
    <>
      {backLink}

      <div className="page-head">
        <div>
          <p className="tech-label mb-1">
            PATH #{path.id} // {path.difficulty_level} — {path.is_published ? 'PUBLISHED' : 'DRAFT'}
          </p>
          <h1>{path.title}</h1>
        </div>
        <Link className="btn btn-primary" to={`/instructor/paths/${path.id}/lessons/new`}>
          + New lesson
        </Link>
      </div>

      {banner.text && (
        <div
          className={`alert ${banner.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
          role="alert"
        >
          {banner.text}
        </div>
      )}

      <section className="panel">
        <p className="tech-label mb-3">LESSONS IN ORDER ({lessons.length})</p>

        {lessons.length === 0 ? (
          <div>
            <p className="text-secondary mb-3">This learning path has no lessons yet.</p>
            <Link className="btn btn-primary" to={`/instructor/paths/${path.id}/lessons/new`}>
              Create the first lesson
            </Link>
          </div>
        ) : (
          <div className="table-responsive">
            <table className="table align-middle admin-table mb-0">
              <thead>
                <tr>
                  <th>#</th>
                  <th>Lesson</th>
                  <th>Status</th>
                  <th>Items</th>
                  <th>Author</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {lessons.map((lesson) => (
                  <tr key={lesson.id}>
                    <td className="text-nowrap fw-bold">{lesson.order_no}</td>
                    <td>
                      <div className="fw-bold">{lesson.title}</div>
                      <span className="tag mt-1">+{lesson.xp_reward} XP</span>
                    </td>
                    <td className="text-nowrap">
                      <span className={lesson.is_published ? 'tag tag--lime' : 'tag tag--dark'}>
                        {lesson.is_published ? 'Published' : 'Draft'}
                      </span>
                    </td>
                    <td className="text-nowrap small">
                      <div>Quiz Qs: {lesson.question_count}</div>
                      <div>Exercises: {lesson.exercise_count}</div>
                    </td>
                    <td className="text-nowrap small">{lesson.author_name}</td>
                    <td className="text-nowrap">
                      <div className="d-flex flex-wrap gap-2">
                        <Link
                          className="btn btn-primary btn-sm"
                          to={`/instructor/lessons/${lesson.id}/edit`}
                        >
                          {lesson.can_edit ? 'Edit' : 'View'}
                        </Link>
                        <Link
                          className="btn btn-outline-primary btn-sm"
                          to={`/instructor/lessons/${lesson.id}/quiz`}
                        >
                          Quiz ({lesson.question_count})
                        </Link>
                        <Link
                          className="btn btn-outline-primary btn-sm"
                          to={`/instructor/lessons/${lesson.id}/exercises`}
                        >
                          Exercises ({lesson.exercise_count})
                        </Link>
                        {lesson.can_edit && (
                          <>
                            <button
                              type="button"
                              className="btn btn-outline-primary btn-sm"
                              disabled={busyId === lesson.id}
                              onClick={() => handleTogglePublish(lesson)}
                            >
                              {lesson.is_published ? 'Unpublish' : 'Publish'}
                            </button>
                            <button
                              type="button"
                              className="btn btn-outline-danger btn-sm"
                              disabled={busyId === lesson.id}
                              onClick={() => handleDelete(lesson)}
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