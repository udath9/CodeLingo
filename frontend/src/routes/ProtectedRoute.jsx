import { Navigate, Outlet, useLocation } from 'react-router-dom'
import PageSpinner from '../components/PageSpinner.jsx'
import { useAuth } from '../context/AuthContext.jsx'
import ForbiddenPage from '../pages/public/ForbiddenPage.jsx'

// Wrap routes that need a login. Pass roles={['admin']} to also require a role.
// This only improves the UI: the server checks the role on every API call anyway.
export default function ProtectedRoute({ roles }) {
  const { user, loading } = useAuth()
  const location = useLocation()

  if (loading) return <PageSpinner />

  if (!user) {
    // Remember where they wanted to go, so we can send them back after login.
    return <Navigate to="/login" replace state={{ from: location }} />
  }

  if (roles && !roles.includes(user.role)) return <ForbiddenPage />

  return <Outlet />
}