import { useEffect, useState } from 'react'
import { listInstructorHistory } from '../../api/admin.js'
import PageSpinner from '../../components/PageSpinner.jsx'

function formatUtc(timestamp) {
  if (!timestamp) return ''
  const parsed = new Date(timestamp.replace(' ', 'T') + 'Z')
  if (Number.isNaN(parsed.getTime())) return timestamp
  return parsed.toLocaleString()
}

function actionTagClass(action) {
  if (action === 'created' || action === 'published') return 'tag tag--lime'
  if (action === 'deleted') return 'tag tag--danger'
  if (action === 'unpublished') return 'tag tag--dark'
  return 'tag'
}

export default function AdminInstructorHistoryPage() {
  const [searchInput, setSearchInput] = useState('')
  const [entityFilter, setEntityFilter] = useState('')
  const [actionFilter, setActionFilter] = useState('')

  const [query, setQuery] = useState({ search: '', entity_type: '', action: '', page: 1 })
  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  useEffect(() => {
    let cancelled = false
    setState((prev) => ({ ...prev, status: 'loading', error: '' }))

    listInstructorHistory({ ...query, limit: 20 })
      .then((data) => {
        if (!cancelled) setState({ status: 'ok', data, error: '' })
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [query, reloadKey])

  function handleSearchSubmit(event) {
    event.preventDefault()
    setQuery({
      search: searchInput,
      entity_type: entityFilter,
      action: actionFilter,
      page: 1,
    })
  }

  function handleReset() {
    setSearchInput('')
    setEntityFilter('')
    setActionFilter('')
    setQuery({ search: '', entity_type: '', action: '', page: 1 })
  }

  return (
    <>
      <div className="page-head">
        <div>
          <p className="tech-label mb-1">03 // ADMIN CONSOLE — AUDIT LOG</p>
          <h1>Instructor history</h1>
        </div>
        <button
          type="button"
          className="btn btn-outline-primary btn-sm"
          onClick={() => setReloadKey((k) => k + 1)}
        >
          Refresh
        </button>
      </div>

      <form className="panel mb-4 admin-filters" onSubmit={handleSearchSubmit}>
        <div>
          <label htmlFor="history-search" className="form-label">
            Search actor or title
          </label>
          <input
            id="history-search"
            type="search"
            className="form-control"
            placeholder="Instructor name or lesson title…"
            value={searchInput}
            onChange={(e) => setSearchInput(e.target.value)}
          />
        </div>

        <div>
          <label htmlFor="history-entity" className="form-label">
            Item type
          </label>
          <select
            id="history-entity"
            className="form-select"
            value={entityFilter}
            onChange={(e) => {
              const next = e.target.value
              setEntityFilter(next)
              setQuery((q) => ({ ...q, entity_type: next, page: 1 }))
            }}
          >
            <option value="">All items</option>
            <option value="path">Learning path</option>
            <option value="lesson">Lesson</option>
            <option value="quiz">Quiz</option>
            <option value="question">Question</option>
            <option value="exercise">Coding exercise</option>
            <option value="test_case">Test case</option>
          </select>
        </div>

        <div>
          <label htmlFor="history-action" className="form-label">
            Action
          </label>
          <select
            id="history-action"
            className="form-select"
            value={actionFilter}
            onChange={(e) => {
              const next = e.target.value
              setActionFilter(next)
              setQuery((q) => ({ ...q, action: next, page: 1 }))
            }}
          >
            <option value="">All actions</option>
            <option value="created">Created</option>
            <option value="updated">Updated</option>
            <option value="published">Published</option>
            <option value="unpublished">Unpublished</option>
            <option value="deleted">Deleted</option>
          </select>
        </div>

        <div className="d-flex gap-2 align-items-end">
          <button type="submit" className="btn btn-primary">
            Search
          </button>
          <button type="button" className="btn btn-outline-primary" onClick={handleReset}>
            Reset
          </button>
        </div>
      </form>

      {state.status === 'loading' && <PageSpinner/>}

      {state.status === 'error' && (
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load instructor history: {state.error}
          </div>
          <button
            type="button"
            className="btn btn-primary"
            onClick={() => setReloadKey((k) => k + 1)}
          >
            Try again
          </button>
        </div>
      )}

      {state.status === 'ok' && (
        <section className="panel">
          <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <p className="tech-label mb-0">
              SHOWING {state.data.logs.length} OF {state.data.pagination.total} EVENTS
            </p>
            <p className="tech-label mb-0">
              PAGE {state.data.pagination.page} / {state.data.pagination.total_pages}
            </p>
          </div>

          {state.data.logs.length === 0 ? (
            <p className="text-secondary mb-0">No instructor actions match your filter yet.</p>
          ) : (
            <div className="table-responsive">
              <table className="table align-middle admin-table mb-0">
                <thead>
                  <tr>
                    <th>When</th>
                    <th>Actor</th>
                    <th>Action</th>
                    <th>Item</th>
                    <th>Details</th>
                  </tr>
                </thead>
                <tbody>
                  {state.data.logs.map((log) => (
                    <tr key={log.id}>
                      <td className="text-nowrap small">{formatUtc(log.created_at)}</td>
                      <td className="text-nowrap">
                        <div className="fw-bold">{log.actor_display_name}</div>
                        <span className="tag">{log.actor_role}</span>
                      </td>
                      <td className="text-nowrap">
                        <span className={actionTagClass(log.action)}>{log.action}</span>
                      </td>
                      <td>
                        <span className="tag me-2">{log.entity_type}</span>
                        <span className="fw-bold">{log.entity_title}</span>
                      </td>
                      <td className="small text-secondary">{log.details || '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {state.data.pagination.total_pages > 1 && (
            <div className="d-flex justify-content-between align-items-center mt-3">
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                disabled={state.data.pagination.page <= 1}
                onClick={() => setQuery((q) => ({ ...q, page: q.page - 1 }))}
              >
                ← Previous
              </button>
              <span className="tech-label">
                PAGE {state.data.pagination.page} OF {state.data.pagination.total_pages}
              </span>
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                disabled={state.data.pagination.page >= state.data.pagination.total_pages}
                onClick={() => setQuery((q) => ({ ...q, page: q.page + 1 }))}
              >
                Next →
              </button>
            </div>
          )}
        </section>
      )}
    </>
  )
}