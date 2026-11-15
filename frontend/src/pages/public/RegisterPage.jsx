import { useState } from 'react'
import { Link } from 'react-router-dom'
import FormField from '../../components/FormField.jsx'
import { useAuth } from '../../context/AuthContext.jsx'

export default function RegisterPage() {
  const { register } = useAuth()
  const [form, setForm] = useState({
    name: '',
    display_name: '',
    email: '',
    password: '',
    confirm: '',
  })
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState('')
  const [submitting, setSubmitting] = useState(false)

  function handleChange(event) {
    const { name, value } = event.target
    setForm((current) => ({ ...current, [name]: value }))
  }

  async function handleSubmit(event) {
    event.preventDefault()
    setErrors({})
    setMessage('')

    // Only a convenience check; the server validates everything again.
    if (form.password !== form.confirm) {
      setErrors({ confirm: 'Passwords do not match.' })
      return
    }

    setSubmitting(true)
    try {
      await register({
        name: form.name,
        display_name: form.display_name,
        email: form.email,
        password: form.password,
      })
      // Registration also logs us in, so GuestRoute sends us to /learn.
    } catch (err) {
      setErrors(err.fields || {})
      setMessage(err.fields ? '' : err.message)
    } finally {
      setSubmitting(false)
    }
  }

  return (
      <div className="auth-panel">
      <p className="tech-label mb-1">ACCESS // NEW USER</p>
      <h1 className="h3 mb-4">Create your account</h1>

      {message && (
        <div className="alert alert-danger" role="alert">
          {message}
        </div>
      )}

      <form onSubmit={handleSubmit}>
        <FormField
          id="name"
          label="Your name"
          autoComplete="name"
          required
          minLength={2}
          maxLength={100}
          value={form.name}
          onChange={handleChange}
          error={errors.name}
        />
        <FormField
          id="display_name"
          label="Display name"
          autoComplete="nickname"
          required
          minLength={3}
          maxLength={30}
          hint="Shown on the leaderboard. Letters, numbers, dots, dashes and underscores."
          value={form.display_name}
          onChange={handleChange}
          error={errors.display_name}
        />
        <FormField
          id="email"
          label="Email"
          type="email"
          autoComplete="email"
          required
          value={form.email}
          onChange={handleChange}
          error={errors.email}
        />
        <FormField
          id="password"
          label="Password"
          type="password"
          autoComplete="new-password"
          required
          minLength={8}
          maxLength={72}
          hint="At least 8 characters."
          value={form.password}
          onChange={handleChange}
          error={errors.password}
        />
        <FormField
          id="confirm"
          label="Confirm password"
          type="password"
          autoComplete="new-password"
          required
          value={form.confirm}
          onChange={handleChange}
          error={errors.confirm}
        />
        <button type="submit" className="btn btn-primary w-100" disabled={submitting}>
          {submitting ? 'Creating account…' : 'Sign up'}
        </button>
      </form>

      <p className="mt-3 text-center">
        Already have an account? <Link to="/login">Log in</Link>
      </p>
    </div>
  )
}