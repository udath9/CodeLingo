import { Link } from 'react-router-dom'
import PageSpinner from '../../components/PageSpinner.jsx'
import { useAuth } from '../../context/AuthContext.jsx'
import { homePathFor } from '../../routes/homePath.js'

export default function LandingPage() {
  const { user, loading } = useAuth()

  if (loading) return <PageSpinner />

  return (
    <section className="text-center py-4">
      <h1 className="display-5 fw-bold">Learn Java, one small win at a time</h1>
      <p className="lead text-secondary">
        Short lessons, quick quizzes and coding challenges. Earn XP, build a streak and level up.
      </p>

      <div className="d-flex flex-wrap justify-content-center gap-2 mt-4">
        {user ? (
          <Link className="btn btn-primary btn-lg" to={homePathFor(user.role)}>
            Continue
          </Link>
        ) : (
          <>
            <Link className="btn btn-primary btn-lg" to="/register">
              Get started
            </Link>
            <Link className="btn btn-outline-primary btn-lg" to="/login">
              I already have an account
            </Link>
          </>
        )}
      </div>

      <p className="mt-5 small">
        <Link className="text-secondary" to="/status">
          System status
        </Link>
      </p>
    </section>
  )
}