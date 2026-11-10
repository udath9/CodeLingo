import { Link, Outlet, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext.jsx'
import { homePathFor } from '../routes/homePath.js'

// The shell around every page: top bar + page content.
export default function AppLayout() {
  const { user, loading, logout } = useAuth()
  const navigate = useNavigate()

  async function handleLogout() {
    await logout()
    navigate('/', { replace: true })
  }

  return (
    <>
      <nav className="navbar bg-body-tertiary border-bottom">
        <div className="container app-shell">
          <Link className="navbar-brand fw-bold" to={user ? homePathFor(user.role) : '/'}>
            CodeLingo
          </Link>

          <div className="d-flex align-items-center gap-2 ms-auto">
            {loading ? null : user ? (
              <>
                <span className="small text-secondary d-none d-sm-inline">{user.display_name}</span>
                <span className="badge text-bg-secondary text-capitalize">{user.role}</span>
                <button type="button" className="btn btn-outline-secondary btn-sm" onClick={handleLogout}>
                  Log out
                </button>
              </>
            ) : (
              <>
                <Link className="btn btn-outline-primary btn-sm" to="/login">
                  Log in
                </Link>
                <Link className="btn btn-primary btn-sm" to="/register">
                  Sign up
                </Link>
              </>
            )}
          </div>
        </div>
      </nav>

      <main className="container py-4 app-shell">
        <Outlet />
      </main>
    </>
  )
}