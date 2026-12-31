import { Link } from 'react-router-dom'
import Logo from '../../components/Logo.jsx'
import PageSpinner from '../../components/PageSpinner.jsx'
import { useAuth } from '../../context/AuthContext.jsx'
import { homePathFor } from '../../routes/homePath.js'

const MECHANICS = [
  { title: 'Learn', text: 'Bite-size programming lessons with clear, runnable examples.' },
  { title: 'Quiz', text: 'Instant feedback and explanations on every single answer.' },
  { title: 'Code', text: 'Write and test real code in an isolated multi-language sandbox.' },
  { title: 'Level up', text: 'Get AI hints when stuck, earn XP, keep streaks alive, and collect badges.' },
]

export default function LandingPage() {
  const { user, loading } = useAuth()

  if (loading) return <PageSpinner />

  return (
    <>
      <section className="hero">
        <div>
          <p className="tech-label mb-0">SYS.BOOT // INTERACTIVE CODING // MULTI-LANGUAGE</p>
          <h1 className="hero-title">
            Learn <mark>Code.</mark>
            <br />
            Level up.
          </h1>
          <p className="hero-lead">
            Short programming lessons, quick quizzes, and hands-on coding challenges across
            languages. Earn XP, keep your streak alive, and climb the leaderboard.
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