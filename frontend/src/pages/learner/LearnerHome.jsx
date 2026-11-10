import { useAuth } from '../../context/AuthContext.jsx'

export default function LearnerHome() {
  const { user } = useAuth()

  return (
    <>
      <h1 className="h3">Hi, {user.display_name}! 👋</h1>
      <p className="text-secondary">Welcome to CodeLingo, your learner home.</p>

      <div className="card shadow-sm">
        <div className="card-body">
          <h2 className="h5">Your learning path</h2>
          <p className="mb-0 text-secondary">
            Your Java Beginner path, with lessons, quizzes and your XP, will appear here soon.
          </p>
        </div>
      </div>
    </>
  )
}