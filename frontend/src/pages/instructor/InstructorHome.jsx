import { useAuth } from '../../context/AuthContext.jsx'

export default function InstructorHome() {
  const { user } = useAuth()

  return (
    <>
      <h1 className="h3">Instructor home</h1>
      <p className="text-secondary">Signed in as {user.display_name}.</p>

      <div className="card shadow-sm">
        <div className="card-body">
          <h2 className="h5">Your content</h2>
          <p className="mb-0 text-secondary">
            Lessons, quizzes and coding exercises you create will be managed here.
          </p>
        </div>
      </div>
    </>
  )
}