import { Link } from 'react-router-dom'
import Logo from '../../components/Logo.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'
import { useAuth } from '../../context/AuthContext.jsx'
import { homePathFor } from '../../routes/homePath.js'

const MECHANICS = [
  { title: 'Learn', text: 'Bite-size Java lessons with clear examples.' },
  { title: 'Quiz', text: 'Instant feedback on every single answer.' },
  { title: 'Level up', text: 'Earn XP, keep streaks alive, collect badges.' },
  { title: 'Code', text: 'Run real Java in a sandbox. Coming soon.' },
]

export default function LandingPage() {
  const { user, loading } = useAuth()

  if (loading) return <PageSpinner />

  return (
    <>
      <section className="hero">
        <div>
          <p className="tech-label mb-0">SYS.BOOT // BEGINNER JAVA // BETA</p>
          <h1 className="hero-title">
            Learn <mark>Java.</mark>
            <br />
            Level up.
          </h1>
          <p className="hero-lead">
            Short lessons, quick quizzes and coding challenges. Earn XP, keep your streak alive and climb the leaderboard.
          </p>
          <div className="d-flex flex-wrap gap-3 mt-4">
            {user ? (
              <Link className="btn btn-primary btn-lg" to={homePathFor(user.role)}>
                Continue →
              </Link>
            ) : (
              <>
                <Link className="btn btn-primary btn-lg" to="/register">
                  Get started →
                </Link>
                <Link className="btn btn-outline-primary btn-lg" to="/login">
                  I have an account
                </Link>
              </>
            )}
          </div>
        </div>

        <div className="hero-art">
          <div className="hero-disc">
            <Logo size={260} />
          </div>
          <span className="tech-label hero-coord">NODE 01 // ONLINE</span>
        </div>
      </section>

      <ol className="mechanics" aria-label="How CodeLingo works">
        {MECHANICS.map((item, index) => (
          <li key={item.title} className="mechanic">
            <span className="tech-label">{String(index + 1).padStart(2, '0')} //</span>
            <strong>{item.title}</strong>
            <span>{item.text}</span>
          </li>
        ))}
      </ol>

      <p className="mt-5 mb-0 tech-label">
        <Link to="/status">SYSTEM STATUS</Link>
      </p>
    </>
  )
}