import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import {
  createInstructorLesson,
  getInstructorLesson,
  updateInstructorLesson,
} from '../../api/instructor.js'
import FormField from '../../components/FormField.jsx'
import MarkdownContent from '../../components/MarkdownContent.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'

const STARTER_MD = `## Topic heading

Explain the Java concept clearly in a few short paragraphs.

\`\`\`java
public class Main {
    public static void main(String[] args) {
        System.out.println("Hello, Java!");
    }
}
\`\`\`

## Things to remember

- Keep examples short and easy to follow.
`

export default function InstructorLessonEditorPage() {
  const { pathId, lessonId } = useParams()
  const isNew = !lessonId
  const navigate = useNavigate()

  const [loadState, setLoadState] = useState({
    status: isNew ? 'ok' : 'loading',
    error: '',
    meta: null,
  })
  const [form, setForm] = useState({
    path_id: pathId ? Number(pathId) : null,
    title: '',
    order_no: '',
    xp_reward: '10',
    is_published: false,
    content_md: isNew ? STARTER_MD : '',
  })
  const [mobilePane, setMobilePane] = useState('write')
  const [errors, setErrors] = useState({})
  const [banner, setBanner] = useState({ type: '', text: '' })
  const [saving, setSaving] = useState(false)

  useEffect(() => {
    if (isNew) {
      setLoadState({ status: 'ok', error: '', meta: { can_edit: true } })
      return
    }

    let cancelled = false
    setLoadState({ status: 'loading', error: '', meta: null })

    getInstructorLesson(lessonId)
      .then((data) => {
        if (cancelled) return
        const l = data.lesson
        setForm({
          path_id: l.path_id,
          title: l.title,
          order_no: String(l.order_no),
          xp_reward: String(l.xp_reward),
          is_published: l.is_published,
          content_md: l.content_md,
        })
        setLoadState({ status: 'ok', error: '', meta: l })
      })
      .catch((err) => {
        if (!cancelled) setLoadState({ status: 'error', error: err.message, meta: null })
      })

    return () => {
      cancelled = true
    }
  }, [isNew, lessonId])

  const backTo = form.path_id ? `/instructor/paths/${form.path_id}/lessons` : '/instructor/paths'
  const readOnly = !isNew && loadState.meta && !loadState.meta.can_edit

  async function handleSubmit(event) {
    event.preventDefault()
    if (readOnly) return

    setSaving(true)
    setErrors({})
    setBanner({ type: '', text: '' })

    const payload = {
      title: form.title,
      content_md: form.content_md,
      xp_reward: form.xp_reward,
      is_published: form.is_published,
    }
    if (form.order_no !== '') payload.order_no = form.order_no

    try {
      if (isNew) {
        const res = await createInstructorLesson({ ...payload, path_id: form.path_id })
        navigate(`/instructor/lessons/${res.lesson.id}/edit`, {
          replace: true,
          state: { justCreated: true },
        })
        setBanner({ type: 'ok', text: 'Lesson created.' })
      } else {
        const res = await updateInstructorLesson(lessonId, payload)
        setForm((prev) => ({
          ...prev,
          order_no: String(res.lesson.order_no),
          xp_reward: String(res.lesson.xp_reward),
          is_published: res.lesson.is_published,
        }))
        setLoadState((prev) => ({ ...prev, meta: res.lesson }))
        setBanner({ type: 'ok', text: 'Lesson saved.' })
      }
    } catch (err) {
      setErrors(err.fields || {})
      if (!err.fields) setBanner({ type: 'error', text: err.message })
    } finally {
      setSaving(false)
    }
  }

  const backLink = (
    <Link to={backTo} className="btn btn-link px-0 mb-2">
      ← Back to lessons
    </Link>
  )

  if (loadState.status === 'loading') {
    return (
      <>
        {backLink}
        <PageSpinner />
      </>
    )
  }

  if (loadState.status === 'error') {
    return (
      <>
        {backLink}
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load lesson: {loadState.error}
          </div>
        </div>
      </>
    )
  }

  return (
    <>
      {backLink}

      <div className="page-head">
        <div>
          <p className="tech-label mb-1">
            {isNew ? 'NEW LESSON' : `LESSON #${lessonId} // AUTHOR: ${loadState.meta?.author_name}`}
          </p>
          <h1>{isNew ? 'Create lesson' : readOnly ? 'View lesson' : 'Edit lesson'}</h1>
        </div>
        <div className="d-flex flex-wrap align-items-center gap-2">
          {!isNew && (
            <>
              <Link
                className="btn btn-outline-primary btn-sm"
                to={`/instructor/lessons/${lessonId}/quiz`}
              >
                Quiz builder →
              </Link>
              <Link
                className="btn btn-outline-primary btn-sm"
                to={`/instructor/lessons/${lessonId}/exercises`}
              >
                Exercises →
              </Link>
            </>
          )}
          <span className={form.is_published ? 'tag tag--lime' : 'tag tag--dark'}>
            {form.is_published ? 'Published' : 'Draft'}
          </span>
        </div>
      </div>

      {readOnly && (
        <div className="alert alert-info" role="status">
          Read-only view: this lesson was created by <strong>{loadState.meta.author_name}</strong>.
          Instructors can only edit lessons they created.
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

      <form onSubmit={handleSubmit}>
        <section className="panel mb-4">
          <div className="row g-3">
            <div className="col-md-6">
              <FormField
                id="title"
                label="Lesson title"
                required
                minLength={3}
                maxLength={200}
                disabled={readOnly}
                placeholder="e.g. Methods in Java"
                value={form.title}
                onChange={(e) => setForm((c) => ({ ...c, title: e.target.value }))}
                error={errors.title}
              />
            </div>

            <div className="col-md-3">
              <FormField
                id="order_no"
                label="Order #"
                type="number"
                min={1}
                max={9999}
                disabled={readOnly}
                hint={isNew ? 'Blank = end' : undefined}
                value={form.order_no}
                onChange={(e) => setForm((c) => ({ ...c, order_no: e.target.value }))}
                error={errors.order_no}
              />
            </div>

            <div className="col-md-3">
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
                error={errors.xp_reward}
              />
            </div>
          </div>

          <div className="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <label className="check-row">
              <input
                type="checkbox"
                disabled={readOnly}
                checked={form.is_published}
                onChange={(e) => setForm((c) => ({ ...c, is_published: e.target.checked }))}
              />
              <span>
                <strong>Published</strong>
                <span className="d-block small text-secondary">
                  Make this lesson visible on the learner path map.
                </span>
              </span>
            </label>

            {!readOnly && (
              <button type="submit" className="btn btn-primary btn-lg" disabled={saving}>
                {saving ? 'Saving…' : isNew ? 'Create lesson' : 'Save lesson'}
              </button>
            )}
          </div>
        </section>

        {/* Mobile Write / Preview toggle */}
        <div className="d-lg-none mb-3">
          <div className="seg" role="group" aria-label="Editor view">
            <button
              type="button"
              aria-pressed={mobilePane === 'write'}
              onClick={() => setMobilePane('write')}
            >
              Write Markdown
            </button>
            <button
              type="button"
              aria-pressed={mobilePane === 'preview'}
              onClick={() => setMobilePane('preview')}
            >
              Live preview
            </button>
          </div>
        </div>

        <div className="md-editor-grid">
          <section className={`panel md-pane${mobilePane === 'write' ? ' is-active' : ''}`}>
            <label htmlFor="content_md" className="form-label d-block mb-2">
              Markdown content
            </label>
            <textarea
              id="content_md"
              required
              minLength={10}
              disabled={readOnly}
              className={`form-control md-textarea${errors.content_md ? ' is-invalid' : ''}`}
              value={form.content_md}
              onChange={(e) => setForm((c) => ({ ...c, content_md: e.target.value }))}
            />
            {errors.content_md ? (
              <div className="invalid-feedback">{errors.content_md}</div>
            ) : (
              <div className="form-text mt-2">
                Supports headings (##), tables, lists and fenced ```java code blocks.
              </div>
            )}
          </section>

          <section className={`panel md-pane${mobilePane === 'preview' ? ' is-active' : ''}`}>
            <p className="tech-label mb-2">LIVE LEARNER PREVIEW</p>
            <div className="md-preview-box">
              {form.title && <h2 className="h3 mb-3">{form.title}</h2>}
              {form.content_md.trim() ? (
                <MarkdownContent>{form.content_md}</MarkdownContent>
              ) : (
                <p className="text-secondary mb-0">Start typing Markdown to see the preview.</p>
              )}
            </div>
          </section>
        </div>
      </form>
    </>
  )
}