import { Navigate, Outlet, useLocation } from 'react-router-dom'
import PageSpinner from '../components/PageSpinner.jsx'
import { useAuth } from '../context/AuthContext.jsx'
import { homePathFor } from './homePath.js'

// For login and register pages: if you are already logged in, go to your home instead.
// This is also what moves you onward right after a successful login or sign-up.
export default function GuestRoute() {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) return <PageSpinner />

  if (user) {
    const from = location.state?.from?.pathname
    return <Navigate to={from || homePathFor(user.role)} replace />
  }

  return <Outlet />
}