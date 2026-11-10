import { useAuth } from '../../context/AuthContext.jsx'

export default function AdminHome() {
  const { user } = useAuth()

  return (
    <>
      <h1 className="h3">Admin home</h1>
      <p className="text-secondary">Signed in as {user.display_name}.</p>

      <div className="card shadow-sm">
        <div className="card-body">
          <h2 className="h5">Platform</h2>
          <p className="mb-0 text-secondary">
            User management, achievements and platform statistics will appear here.
          </p>
        </div>
      </div>
    </>
  )
}