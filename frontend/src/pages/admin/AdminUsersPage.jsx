import { useEffect, useState } from 'react'
import { deleteAdminUser, listAdminUsers, updateAdminUser } from '../../api/admin.js'
import PageSpinner from '../../components/PageSpinner.jsx'
import { useAuth } from '../../context/AuthContext.jsx'

function UserRow({ row, isSelf, onUpdated, onDeleted }) {
  const [role, setRole] = useState(row.role)
  const [status, setStatus] = useState(row.status)
  const [saving, setSaving] = useState(false)
  const [deleting, setDeleting] = useState(false)
  const [feedback, setFeedback] = useState({ type: '', text: '' })

  // Sync local dropdowns if parent re-fetches updated data.
  useEffect(() => {
    setRole(row.role)
    setStatus(row.status)
  }, [row.role, row.status])

  const dirty = role !== row.role || status !== row.status

  async function handleSave() {
    setSaving(true)
    setFeedback({ type: '', text: '' })
    try {
      const data = await updateAdminUser(row.id, { role, status })
      onUpdated(data.user)
      setFeedback({ type: 'ok', text: 'Saved' })
    } catch (err) {
      setFeedback({ type: 'error', text: err.message })
    } finally {
      setSaving(false)
    }
  }

  async function handleDelete() {
    const ok = window.confirm(
      `Delete ${row.display_name} (${row.email})?\nTheir account will be anonymised and they will lose access.`
    )
    if (!ok) return

    setDeleting(true)
    setFeedback({ type: '', text: '' })
    try {
      await deleteAdminUser(row.id)
      onDeleted(row.id)
    } catch (err) {
      setFeedback({ type: 'error', text: err.message })
      setDeleting(false)
    }
  }

  return (
    <tr>
      <td>
        <div className="fw-bold">
          {row.display_name}{' '}
          {isSelf && <span className="tag tag--lime ms-1">YOU</span>}
          {row.status === 'suspended' && <span className="tag tag--danger ms-1">SUSPENDED</span>}
        </div>
        <div className="small text-secondary">{row.name}</div>
        <div className="small text-secondary">{row.email}</div>
      </td>

      <td className="text-nowrap">
        <span className="tag">LVL {row.level}</span>
        <div className="small text-secondary mt-1">{row.total_xp} XP</div>
      </td>

      <td>
        <select
          aria-label={`Role for ${row.display_name}`}
          className="form-select form-select-sm"
          value={role}
          disabled={isSelf || saving || deleting}
          onChange={(e) => {
            setRole(e.target.value)
            setFeedback({ type: '', text: '' })
          }}
        >
          <option value="learner">learner</option>
          <option value="instructor">instructor</option>
          <option value="admin">admin</option>
        </select>
      </td>

      <td>
        <select
          aria-label={`Status for ${row.display_name}`}
          className="form-select form-select-sm"
          value={status}
          disabled={isSelf || saving || deleting}
          onChange={(e) => {
            setStatus(e.target.value)
            setFeedback({ type: '', text: '' })
          }}
        >
          <option value="active">active</option>
          <option value="pending">pending</option>
          <option value="suspended">suspended</option>
        </select>
      </td>

      <td className="text-nowrap">
        <div className="d-flex flex-wrap gap-2">
          <button
            type="button"
            className="btn btn-primary btn-sm"
            disabled={isSelf || !dirty || saving || deleting}
            onClick={handleSave}
          >
            {saving ? 'Saving…' : 'Save'}
          </button>
          <button
            type="button"
            className="btn btn-outline-danger btn-sm"
            disabled={isSelf || saving || deleting}
            onClick={handleDelete}
          >
            {deleting ? '…' : 'Delete'}
          </button>
        </div>
        {feedback.text && (
          <div
            className={`small mt-1 fw-bold ${
              feedback.type === 'error' ? 'text-danger' : 'text-success'
            }`}
          >
            {feedback.text}
          </div>
        )}
      </td>
    </tr>
  )
}

export default function AdminUsersPage() {
  const { user: currentUser } = useAuth()

  // Input values while typing
  const [searchInput, setSearchInput] = useState('')
  const [roleFilter, setRoleFilter] = useState('')
  const [statusFilter, setStatusFilter] = useState('')

  // Committed query sent to the server
  const [query, setQuery] = useState({ search: '', role: '', status: '', page: 1 })
  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  useEffect(() => {
    let cancelled = false
    setState((prev) => ({ ...prev, status: 'loading', error: '' }))

    listAdminUsers({ ...query, limit: 15 })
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
    setQuery({ search: searchInput, role: roleFilter, status: statusFilter, page: 1 })
  }

  function handleReset() {
    setSearchInput('')
    setRoleFilter('')
    setStatusFilter('')
    setQuery({ search: '', role: '', status: '', page: 1 })
  }

  function handleUserUpdated(updated) {
    setState((prev) => {
      if (!prev.data) return prev
      return {
        ...prev,
        data: {
          ...prev.data,
          users: prev.data.users.map((u) => (u.id === updated.id ? { ...u, ...updated } : u)),
        },
      }
    })
  }

  function handleUserDeleted(deletedId) {
    setState((prev) => {
      if (!prev.data) return prev
      const nextUsers = prev.data.users.filter((u) => u.id !== deletedId)
      return {
        ...prev,
        data: {
          ...prev.data,
          users: nextUsers,
          pagination: {
            ...prev.data.pagination,
            total: Math.max(0, prev.data.pagination.total - 1),
          },
        },
      }
    })
  }

  return (
    <>
      <div className="page-head">
        <div>
          <p className="tech-label mb-1">04 // ADMIN CONSOLE — ACCOUNTS</p>
          <h1>User management</h1>
        </div>
        <span className="tag tag--lime">DIRECTORY</span>
      </div>

      <form className="panel mb-4 admin-filters" onSubmit={handleSearchSubmit}>
        <div className="admin-filter-search">
          <label htmlFor="admin-user-search" className="form-label">
            Search users
          </label>
          <input
            id="admin-user-search"
            type="search"
            className="form-control"
            placeholder="Name, display name or email…"
            value={searchInput}
            onChange={(e) => setSearchInput(e.target.value)}
          />
        </div>

        <div>
          <label htmlFor="admin-role-filter" className="form-label">
            Role
          </label>
          <select
            id="admin-role-filter"
            className="form-select"
            value={roleFilter}
            onChange={(e) => {
              const next = e.target.value
              setRoleFilter(next)
              setQuery((q) => ({ ...q, role: next, page: 1 }))
            }}
          >
            <option value="">All roles</option>
            <option value="learner">Learner</option>
            <option value="instructor">Instructor</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div>
          <label htmlFor="admin-status-filter" className="form-label">
            Status
          </label>
          <select
            id="admin-status-filter"
            className="form-select"
            value={statusFilter}
            onChange={(e) => {
              const next = e.target.value
              setStatusFilter(next)
              setQuery((q) => ({ ...q, status: next, page: 1 }))
            }}
          >
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="pending">Pending</option>
            <option value="suspended">Suspended</option>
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

      {state.status === 'loading' && <PageSpinner />}

      {state.status === 'error' && (
        <div className="panel">
          <div className="alert alert-danger" role="alert">
            Could not load users: {state.error}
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
              SHOWING {state.data.users.length} OF {state.data.pagination.total} USERS
            </p>
            <p className="tech-label mb-0">
              PAGE {state.data.pagination.page} / {state.data.pagination.total_pages}
            </p>
          </div>

          {state.data.users.length === 0 ? (
            <p className="text-secondary mb-0">No users match your search.</p>
          ) : (
            <div className="table-responsive">
              <table className="table align-middle admin-table mb-0">
                <thead>
                  <tr>
                    <th>User</th>
                    <th>Progress</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {state.data.users.map((row) => (
                    <UserRow
                      key={row.id}
                      row={row}
                      isSelf={row.id === currentUser.id}
                      onUpdated={handleUserUpdated}
                      onDeleted={handleUserDeleted}
                    />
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