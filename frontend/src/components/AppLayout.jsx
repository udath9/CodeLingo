import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom'
import { useAuth } from '../context/AuthContext.jsx'
import { useProgress } from '../context/ProgressContext.jsx'
import { useOnlineStatus } from '../hooks/useOnlineStatus.js'
import { usePwaInstall } from '../hooks/usePwaInstall.js'
import { homePathFor } from '../routes/homePath.js'
import Logo from './Logo.jsx'
import PwaBanners from './PwaBanners.jsx'

// `short` is the label used in the cramped mobile bottom bar.
// `end: true` stops `/admin` or `/instructor` from staying active on sub-pages.
function navItemsFor(role) {
  if (role === 'admin') {
    return [
      { to: '/admin', label: 'Home', short: 'Home', end: true },
      { to: '/admin/achievements', label: 'Achievements', short: 'Badges' },
      { to: '/admin/instructor-history', label: 'Instructor', short: 'History' },
      { to: '/admin/users', label: 'User Management', short: 'Users' },
    ]
  }

  if (role === 'instructor') {
    return [
      { to: '/instructor', label: 'Home', short: 'Home', end: true },
      { to: '/instructor/composer', label: 'AI Composer', short: 'Compose' },
      { to: '/instructor/paths', label: 'Paths & Lessons', short: 'Content' },
      { to: '/learn', label: 'Learner View', short: 'Preview' },
    ]
  }

  return [
    { to: '/learn', label: 'Home', short: 'Home' },
    { to: '/progress', label: 'Progress', short: 'Stats' },
    { to: '/achievements', label: 'Badges', short: 'Badges' },
    { to: '/leaderboard', label: 'Ranks', short: 'Ranks' },
  ]
}

function Brand({ to }) {
  return (
    <Link className="brand" to={to}>
      <span className="brand-mark">
        <Logo size={38} decorative />
      </span>
      <span className="brand-text">CODELINGO</span>
    </Link>
  )
}

const linkClass = ({ isActive }) => `side-link${isActive ? ' is-active' : ''}`

// The frame around every page: a sidebar (desktop) or top bar + bottom tabs (mobile) when logged in,
// a simple header when logged out.
export default function AppLayout() {
  const { user, loading, logout } = useAuth()
  const { data: progress } = useProgress()
  const isOnline = useOnlineStatus()
  const { canInstall, promptInstall, showIosHint, dismissIosHint } = usePwaInstall()
  const navigate = useNavigate()

  async function handleLogout() {
    await logout()
    navigate('/', { replace: true })
  }

  const skipLink = (
    <a className="skip-link" href="#main">
      Skip to content
    </a>
  )

  const iosBanner = showIosHint ? (
    <div className="pwa-ios-hint" role="note">
      <span>
        Install CodeLingo on iOS: tap <strong>Share</strong> then{' '}
        <strong>Add to Home Screen</strong>.
      </span>
      <button
        type="button"
        className="btn btn-outline-primary btn-sm"
        onClick={dismissIosHint}
        aria-label="Dismiss install tip"
      >
        Got it
      </button>
    </div>
  ) : null

  // Still asking the server who we are: show only the page (its own spinner).
  if (loading) {
    return (
      <>
        {skipLink}
        <main id="main" className="public-main">
          <PwaBanners />
          <Outlet />
        </main>
      </>
    )
  }

  if (!user) {
    return (
      <>
        {skipLink}
        <header className="public-head on-dark">
          <Brand to="/" />
          <div className="d-flex align-items-center gap-2">
            {canInstall && (
              <button
                type="button"
                className="btn btn-outline-primary btn-sm"
                onClick={promptInstall}
              >
                Install app
              </button>
            )}
            <Link className="btn btn-outline-primary btn-sm" to="/login">
              Log in
            </Link>
            <Link className="btn btn-primary btn-sm" to="/register">
              Sign up
            </Link>
          </div>
        </header>
        <main id="main" className="public-main">
          <PwaBanners />
          {iosBanner}
          <Outlet />
        </main>
      </>
    )
  }

  const items = navItemsFor(user.role)
  const isLearner = user.role === 'learner'

  return (
    <div className="app">
      {skipLink}

      <aside className="sidebar on-dark">
        <Brand to={homePathFor(user.role)} />
        <p className="tech-label mt-2 mb-4">SYS // BETA 0.1</p>

        <nav aria-label="Main" className="side-nav">
          {items.map((item, index) => (
            <NavLink key={item.to} to={item.to} end={item.end} className={linkClass}>
              <span className="side-index">{String(index + 1).padStart(2, '0')}</span>
              <span>{item.label}</span>
            </NavLink>
          ))}
        </nav>

        <div className="side-user">
          {canInstall && (
            <button
              type="button"
              className="btn btn-outline-primary btn-sm w-100 mb-3"
              onClick={promptInstall}
            >
              + Install app
            </button>
          )}
          <p className="tech-label mb-1">UID-{String(user.id).padStart(4, '0')}</p>
          <p className="side-name">{user.display_name}</p>
          <div className="d-flex flex-wrap gap-2 mb-3">
            <span className="tag tag--lime">{user.role}</span>
            {!isOnline && <span className="tag">OFFLINE</span>}
            {isLearner && progress && <span className="tag">LVL {progress.xp.level}</span>}
            {isLearner && progress && <span className="tag">STREAK {progress.streak.current}</span>}
          </div>
          <div className="d-flex gap-2">
            <Link className="btn btn-primary btn-sm flex-fill" to="/profile">
              Profile
            </Link>
            <button
              type="button"
              className="btn btn-outline-primary btn-sm flex-fill"
              onClick={handleLogout}
            >
              Log out
            </button>
          </div>
        </div>
      </aside>

      <header className="topbar on-dark">
        <Brand to={homePathFor(user.role)} />
        <div className="d-flex align-items-center gap-2">
          {canInstall && (
            <button
              type="button"
              className="btn btn-outline-primary btn-sm"
              onClick={promptInstall}
            >
              Install
            </button>
          )}
          {isLearner && progress && <span className="tag tag--lime">LVL {progress.xp.level}</span>}
          <Link className="btn btn-primary btn-sm" to="/profile">
            Profile
          </Link>
          <button type="button" className="btn btn-outline-primary btn-sm" onClick={handleLogout}>
            Exit
          </button>
        </div>
      </header>

      <main id="main" className="app-main">
        <div className="page">
          <PwaBanners />
          {iosBanner}
          <Outlet />
        </div>
      </main>

      <nav className="bottomnav on-dark" aria-label="Main (mobile)">
        {items.map((item, index) => (
          <NavLink key={item.to} to={item.to} end={item.end} className={linkClass}>
            <span className="side-index">{String(index + 1).padStart(2, '0')}</span>
            <span>{item.short}</span>
          </NavLink>
        ))}
      </nav>
    </div>
  )
}