import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import * as profileApi from '../../api/profile.js'
import FormField from '../../components/FormField.jsx'
import { useAuth } from '../../context/AuthContext.jsx'

const COMMON_TIMEZONES = [
  'Asia/Colombo',
  'UTC',
  'Asia/Kolkata',
  'Asia/Singapore',
  'Asia/Dubai',
  'Asia/Tokyo',
  'Europe/London',
  'Europe/Berlin',
  'America/New_York',
  'America/Chicago',
  'America/Los_Angeles',
  'Australia/Sydney',
]

export default function ProfilePage() {
  const { user, updateUser, clearUser } = useAuth()
  const navigate = useNavigate()

  // Section 1: profile details
  const [profile, setProfile] = useState({
    name: user.name || '',
    display_name: user.display_name || '',
    timezone: user.timezone || 'Asia/Colombo',
    show_on_leaderboard: user.show_on_leaderboard !== false,
  })
  const [profileErrors, setProfileErrors] = useState({})
  const [profileMsg, setProfileMsg] = useState({ type: '', text: '' })
  const [savingProfile, setSavingProfile] = useState(false)

  // Section 2: change password
  const [pw, setPw] = useState({
    current_password: '',
    new_password: '',
    confirm_password: '',
  })
  const [pwErrors, setPwErrors] = useState({})
  const [pwMsg, setPwMsg] = useState({ type: '', text: '' })
  const [savingPw, setSavingPw] = useState(false)

  // Section 3: delete account
  const [deletePassword, setDeletePassword] = useState('')
  const [deleteConfirm, setDeleteConfirm] = useState(false)
  const [deleteErrors, setDeleteErrors] = useState({})
  const [deleteErrorMsg, setDeleteErrorMsg] = useState('')
  const [deleting, setDeleting] = useState(false)

  // Keep the user's existing timezone in the dropdown even if it is not in the short list.
  const timezones = COMMON_TIMEZONES.includes(profile.timezone)
    ? COMMON_TIMEZONES
    : [profile.timezone, ...COMMON_TIMEZONES]

  async function handleProfileSubmit(event) {
    event.preventDefault()
    setSavingProfile(true)
    setProfileErrors({})
    setProfileMsg({ type: '', text: '' })

    try {
      const data = await profileApi.updateProfile(profile)
      updateUser(data.user)
      setProfileMsg({ type: 'ok', text: 'Profile updated.' })
    } catch (err) {
      setProfileErrors(err.fields || {})
      if (!err.fields) setProfileMsg({ type: 'error', text: err.message })
    } finally {
      setSavingProfile(false)
    }
  }

  async function handlePasswordSubmit(event) {
    event.preventDefault()
    setPwErrors({})
    setPwMsg({ type: '', text: '' })

    if (pw.new_password !== pw.confirm_password) {
      setPwErrors({ confirm_password: 'New passwords do not match.' })
      return
    }

    setSavingPw(true)
    try {
      await profileApi.changePassword({
        current_password: pw.current_password,
        new_password: pw.new_password,
      })
      setPw({ current_password: '', new_password: '', confirm_password: '' })
      setPwMsg({ type: 'ok', text: 'Password changed.' })
    } catch (err) {
      setPwErrors(err.fields || {})
      if (!err.fields) setPwMsg({ type: 'error', text: err.message })
    } finally {
      setSavingPw(false)
    }
  }

  async function handleDeleteSubmit(event) {
    event.preventDefault()
    setDeleteErrors({})
    setDeleteErrorMsg('')

    if (!deleteConfirm) {
      setDeleteErrorMsg('Tick the confirmation box first.')
      return
    }

    setDeleting(true)
    try {
      await profileApi.deleteAccount(deletePassword)
      clearUser()
      navigate('/', { replace: true })
    } catch (err) {
      setDeleteErrors(err.fields || {})
      if (!err.fields) setDeleteErrorMsg(err.message)
    } finally {
      setDeleting(false)
    }
  }

  return (
    <>
      <div className="page-head">
        <div>
          <p className="tech-label mb-1">UID-{String(user.id).padStart(4, '0')} // ACCOUNT</p>
          <h1>Profile</h1>
        </div>
        <span className="tag tag--lime">{user.role}</span>
      </div>

      <div className="profile-grid">
        {/* Profile details */}
        <section className="panel">
          <p className="tech-label mb-1">01 // IDENTITY</p>
          <h2 className="h4 mb-3">Account details</h2>

          {profileMsg.text && (
            <div
              className={`alert ${profileMsg.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
              role="alert"
            >
              {profileMsg.text}
            </div>
          )}

          <form onSubmit={handleProfileSubmit}>
            <div className="mb-3">
              <label htmlFor="profile_email" className="form-label">
                Email
              </label>
              <input
                id="profile_email"
                type="email"
                className="form-control"
                value={user.email}
                disabled
              />
              <div className="form-text">Email cannot be changed in version 1.</div>
            </div>

            <FormField
              id="name"
              label="Your name"
              required
              minLength={2}
              maxLength={100}
              value={profile.name}
              onChange={(e) => setProfile((c) => ({ ...c, name: e.target.value }))}
              error={profileErrors.name}
            />

            <FormField
              id="display_name"
              label="Display name"
              required
              minLength={3}
              maxLength={30}
              hint="Shown on the leaderboard. Letters, numbers, dots, dashes and underscores."
              value={profile.display_name}
              onChange={(e) => setProfile((c) => ({ ...c, display_name: e.target.value }))}
              error={profileErrors.display_name}
            />

            <div className="mb-3">
              <label htmlFor="timezone" className="form-label">
                Timezone
              </label>
              <select
                id="timezone"
                className={`form-select${profileErrors.timezone ? ' is-invalid' : ''}`}
                value={profile.timezone}
                onChange={(e) => setProfile((c) => ({ ...c, timezone: e.target.value }))}
              >
                {timezones.map((tz) => (
                  <option key={tz} value={tz}>
                    {tz}
                  </option>
                ))}
              </select>
              {profileErrors.timezone ? (
                <div className="invalid-feedback">{profileErrors.timezone}</div>
              ) : (
                <div className="form-text">Used to calculate your daily streak.</div>
              )}
            </div>

            <label className="check-row mb-4">
              <input
                type="checkbox"
                checked={profile.show_on_leaderboard}
                onChange={(e) =>
                  setProfile((c) => ({ ...c, show_on_leaderboard: e.target.checked }))
                }
              />
              <span>
                <strong>Show me on the leaderboard</strong>
                <span className="d-block small text-secondary">
                  Turn off to hide your display name and rank from other learners.
                </span>
              </span>
            </label>

            <button type="submit" className="btn btn-primary" disabled={savingProfile}>
              {savingProfile ? 'Saving…' : 'Save changes'}
            </button>
          </form>
        </section>

        {/* Change password */}
        <section className="panel">
          <p className="tech-label mb-1">02 // SECURITY</p>
          <h2 className="h4 mb-3">Change password</h2>

          {pwMsg.text && (
            <div
              className={`alert ${pwMsg.type === 'error' ? 'alert-danger' : 'alert-ok'}`}
              role="alert"
            >
              {pwMsg.text}
            </div>
          )}

          <form onSubmit={handlePasswordSubmit}>
            <FormField
              id="current_password"
              label="Current password"
              type="password"
              autoComplete="current-password"
              required
              value={pw.current_password}
              onChange={(e) => setPw((c) => ({ ...c, current_password: e.target.value }))}
              error={pwErrors.current_password}
            />

            <FormField
              id="new_password"
              label="New password"
              type="password"
              autoComplete="new-password"
              required
              minLength={8}
              maxLength={72}
              hint="At least 8 characters."
              value={pw.new_password}
              onChange={(e) => setPw((c) => ({ ...c, new_password: e.target.value }))}
              error={pwErrors.new_password}
            />

            <FormField
              id="confirm_password"
              label="Confirm new password"
              type="password"
              autoComplete="new-password"
              required
              value={pw.confirm_password}
              onChange={(e) => setPw((c) => ({ ...c, confirm_password: e.target.value }))}
              error={pwErrors.confirm_password}
            />

            <button type="submit" className="btn btn-success" disabled={savingPw}>
              {savingPw ? 'Updating…' : 'Update password'}
            </button>
          </form>
        </section>
      </div>

      {/* Delete account */}
      <section className="panel panel--danger mt-4">
        <p className="tech-label mb-1">03 // DANGER ZONE</p>
        <h2 className="h4 mb-2">Delete account</h2>
        <p className="text-secondary mb-3">
          This permanently anonymises your account and logs you out. You will not be able to log
          back in.
        </p>

        {deleteErrorMsg && (
          <div className="alert alert-danger" role="alert">
            {deleteErrorMsg}
          </div>
        )}

        <form onSubmit={handleDeleteSubmit} style={{ maxWidth: 440 }}>
          <FormField
            id="password"
            label="Confirm your password"
            type="password"
            autoComplete="current-password"
            required
            value={deletePassword}
            onChange={(e) => setDeletePassword(e.target.value)}
            error={deleteErrors.password}
          />

          <label className="check-row mb-3">
            <input
              type="checkbox"
              checked={deleteConfirm}
              onChange={(e) => setDeleteConfirm(e.target.checked)}
            />
            <span>I understand this cannot be undone.</span>
          </label>

          <button type="submit" className="btn btn-danger" disabled={deleting}>
            {deleting ? 'Deleting…' : 'Delete my account'}
          </button>
        </form>
      </section>
    </>
  )
}