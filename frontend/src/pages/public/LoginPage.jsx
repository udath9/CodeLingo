import { useState } from 'react'
import { Link } from 'react-router-dom'
import FormField from '../../components/FormField.jsx'
import { useAuth } from '../../context/AuthContext.jsx'

export default function LoginPage() {
  const { login } = useAuth()
  const [form, setForm] = useState({ email: '', password: '' })
  const [errors, setErrors] = useState({}) // per-field messages from the server
  const [message, setMessage] = useState('') // general message (wrong password, too many attempts...)
  const [submitting, setSubmitting] = useState(false)

  function handleChange(event) {
    const { name, value } = event.target
    setForm((current) => ({ ...current, [name]: value }))
  }

  async function handleSubmit(event) {
    event.preventDefault()
    setSubmitting(true)
    setErrors({})
    setMessage('')

    try {
      // On success the user state changes and GuestRoute sends us to the right page.
      await login(form.email, form.password)
    } catch (err) {
      setErrors(err.fields || {})
      setMessage(err.fields ? '' : err.message)
    } finally {
      setSubmitting(false)
    }
  }

  return (
      <div className="auth-panel">
      <p className="tech-label mb-1">ACCESS // LOGIN</p>
      <h1 className="h3 mb-4">Log in</h1>

      {message && (
        <div className="alert alert-danger" role="alert">
          {message}
        </div>
      )}

      <form onSubmit={handleSubmit}>
        <FormField
          id="email"
          label="Email"
          type="email"
          autoComplete="username"
          required
          value={form.email}
          onChange={handleChange}
          error={errors.email}
        />
        <FormField
          id="password"
          label="Password"
          type="password"
          autoComplete="current-password"
          required
          value={form.password}
          onChange={handleChange}
          error={errors.password}
        />
        <button type="submit" className="btn btn-primary w-100" disabled={submitting}>
          {submitting ? 'Logging in…' : 'Log in'}
        </button>
      </form>

      <p className="mt-3 text-center">
        New here? <Link to="/register">Create an account</Link>
      </p>
    </div>
  )
}