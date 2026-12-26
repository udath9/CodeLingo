import { useEffect, useState } from 'react'
import {
  createAdminAchievement,
  deleteAdminAchievement,
  listAdminAchievements,
  updateAdminAchievement,
} from '../../api/admin.js'
import FormField from '../../components/FormField.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'

const EMPTY_FORM = {
  name: '',
  description: '',
  icon: '🏅',
  criteria_type: 'lessons_completed',
  criteria_value: '1',
  xp_bonus: '20',
}

export default function AdminAchievementsPage() {
  const [reloadKey, setReloadKey] = useState(0)
  const [state, setState] = useState({ status: 'loading', data: null, error: '' })

  const [editingId, setEditingId] = useState(null)
  const [form, setForm] = useState(EMPTY_FORM)
  const [errors, setErrors] = useState({})
  const [banner, setBanner] = useState({ type: '', text: '' })
  const [saving, setSaving] = useState(false)
  const [deletingId, setDeletingId] = useState(null)

  useEffect(() => {
    let cancelled = false
    setState((prev) => ({ ...prev, status: 'loading', error: '' }))

    listAdminAchievements()
      .then((data) => {
        if (!cancelled) setState({ status: 'ok', data, error: '' })
      })
      .catch((err) => {
        if (!cancelled) setState({ status: 'error', data: null, error: err.message })
      })

    return () => {
      cancelled = true
    }
  }, [reloadKey])

  function startCreate() {
    setEditingId(null)
    setForm(EMPTY_FORM)
    setErrors({})
    setBanner({ type: '', text: '' })
  }

  function startEdit(item) {
    setEditingId(item.id)
    setForm({
      name: item.name,
      description: item.description,
      icon: item.icon || '',
      criteria_type: item.criteria_type,
      criteria_value: String(item.criteria_value),
      xp_bonus: String(item.xp_bonus),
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
      name: form.name,
      description: form.description,
      icon: form.icon,
      criteria_type: form.criteria_type,
      criteria_value: form.criteria_value,
      xp_bonus: form.xp_bonus,
    }

    try {
      if (editingId === null) {
        const res = await createAdminAchievement(payload)
        setState((prev) => ({
          ...prev,
          data: {
            ...prev.data,
            achievements: [...prev.data.achievements, res.achievement],
          },
        }))
        setForm(EMPTY_FORM)
        setBanner({ type: 'ok', text: `Created "${res.achievement.name}".` })
      } else {
        const res = await updateAdminAchievement(editingId, payload)
        setState((prev) => ({
          ...prev,
          data: {
            ...prev.data,
            achievements: prev.data.achievements.map((a) =>
              a.id === editingId ? res.achievement : a
            ),
          },
        }))
        setEditingId(null)
        setForm(EMPTY_FORM)
        setBanner({ type: 'ok', text: `Updated "${res.achievement.name}".` })
      }
    } catch (err) {
      setErrors(err.fields || {})
      if (!err.fields) setBanner({ type: 'error', text: err.message })
    } finally {
      setSaving(false)
    }
  }

  async function handleDelete(item) {
    const ok = window.confirm(
      `Delete achievement "${item.name}"?\nUsers who earned it will also lose this badge record.`
    )
    if (!ok) return

    setDeletingId(item.id)
    setBanner({ type: '', text: '' })
    try {
      await deleteAdminAchievement(item.id)
      setState((prev) => ({
        ...prev,
        data: {
          ...prev.data,
          achievements: prev.data.achievements.filter((a) => a.id !== item.id),
        },
      }))
      if (editingId === item.id) startCreate()
      setBanner({ type: 'ok', text: `Deleted "${item.name}".` })
    } catch (err) {
      setBanner({ type: 'error', text: err.message })
    } finally {
      setDeletingId(null)
    }
  }

  const header = (
    <div className="page-head">
      <div>
        <p className="tech-label mb-1">02 // ADMIN CONSOLE — BADGES</p>
        <h1>Achievements</h1>
      </div>
      <span className="tag tag--lime">EDITOR</span>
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
            Could not load achievements: {state.error}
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

  const { achievements, criteria_types: criteriaTypes } = state.data
  const criteriaLabels = Object.fromEntries(criteriaTypes.map((c) => [c.value, c.label]))

  return (
    <>
      {header}

      <section className="panel mb-4">
        <div className="d-flex justify-content-between align-items-center mb-3">
          <div>
            <p className="tech-label mb-1">
              {editingId === null ? 'NEW BADGE' : `EDITING BADGE #${editingId}`}
            </p>
            <h2 className="h5 mb-0">
              {editingId === null ? 'Create achievement' : 'Edit achievement'}
            </h2>
          </div>
          {editingId !== null && (
            <button type="button" className="btn btn-outline-primary btn-sm" onClick={startCreate}>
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
            <div className="col-md-6">
              <FormField
                id="name"
                label="Badge name"
                required
                minLength={2}
                maxLength={100}
                value={form.name}
                onChange={(e) => setForm((c) => ({ ...c, name: e.target.value }))}
                error={errors.name}
              />
            </div>

            <div className="col-md-2">
              <FormField
                id="icon"
                label="Icon"
                maxLength={50}
                hint="Emoji"
                value={form.icon}
                onChange={(e) => setForm((c) => ({ ...c, icon: e.target.value }))}
                error={errors.icon}
              />
            </div>

            <div className="col-md-4">
              <FormField
                id="xp_bonus"
                label="XP bonus"
                type="number"
                required
                min={0}
                max={500}
                value={form.xp_bonus}
                onChange={(e) => setForm((c) => ({ ...c, xp_bonus: e.target.value }))}
                error={errors.xp_bonus}
              />
            </div>

            <div className="col-12">
              <FormField
                id="description"
                label="Description"
                required
                minLength={5}
                maxLength={255}
                value={form.description}
                onChange={(e) => setForm((c) => ({ ...c, description: e.target.value }))}
                error={errors.description}
              />
            </div>

            <div className="col-md-8">
              <div className="mb-3">
                <label htmlFor="criteria_type" className="form-label">
                  Unlock rule
                </label>
                <select
                  id="criteria_type"
                  className={`form-select${errors.criteria_type ? ' is-invalid' : ''}`}
                  value={form.criteria_type}
                  onChange={(e) => setForm((c) => ({ ...c, criteria_type: e.target.value }))}
                >
                  {criteriaTypes.map((c) => (
                    <option key={c.value} value={c.value}>
                      {c.label}
                    </option>
                  ))}
                </select>
                {errors.criteria_type && (
                  <div className="invalid-feedback">{errors.criteria_type}</div>
                )}
              </div>
            </div>

            <div className="col-md-4">
              <FormField
                id="criteria_value"
                label="Target value"
                type="number"
                required
                min={1}
                max={10000}
                value={form.criteria_value}
                onChange={(e) => setForm((c) => ({ ...c, criteria_value: e.target.value }))}
                error={errors.criteria_value}
              />
            </div>
          </div>

          <button type="submit" className="btn btn-primary" disabled={saving}>
            {saving
              ? 'Saving…'
              : editingId === null
                ? 'Create achievement'
                : 'Save achievement'}
          </button>
        </form>
      </section>

      <section className="panel">
        <p className="tech-label mb-3">ALL ACHIEVEMENTS ({achievements.length})</p>

        {achievements.length === 0 ? (
          <p className="text-secondary mb-0">No achievements configured yet.</p>
        ) : (
          <div className="table-responsive">
            <table className="table align-middle admin-table mb-0">
              <thead>
                <tr>
                  <th>Badge</th>
                  <th>Rule</th>
                  <th>XP</th>
                  <th>Earned</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                {achievements.map((item) => (
                  <tr key={item.id}>
                    <td>
                      <div className="d-flex align-items-center gap-2">
                        <span className="fs-4" aria-hidden="true">
                          {item.icon || '🏅'}
                        </span>
                        <div>
                          <div className="fw-bold">{item.name}</div>
                          <div className="small text-secondary">{item.description}</div>
                        </div>
                      </div>
                    </td>
                    <td className="small">
                      <div>{criteriaLabels[item.criteria_type] || item.criteria_type}</div>
                      <span className="tag mt-1">TARGET {item.criteria_value}</span>
                    </td>
                    <td className="text-nowrap">
                      <span className="tag tag--lime">+{item.xp_bonus} XP</span>
                    </td>
                    <td className="text-nowrap">{item.earned_count}</td>
                    <td className="text-nowrap">
                      <div className="d-flex gap-2">
                        <button
                          type="button"
                          className="btn btn-outline-primary btn-sm"
                          onClick={() => startEdit(item)}
                        >
                          Edit
                        </button>
                        <button
                          type="button"
                          className="btn btn-outline-danger btn-sm"
                          disabled={deletingId === item.id}
                          onClick={() => handleDelete(item)}
                        >
                          {deletingId === item.id ? '…' : 'Delete'}
                        </button>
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