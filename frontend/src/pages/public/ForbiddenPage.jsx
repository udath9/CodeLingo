import { Link } from 'react-router-dom'
import { useAuth } from '../../context/AuthContext.jsx'
import { homePathFor } from '../../routes/homePath.js'

export default function ForbiddenPage() {
  const { user } = useAuth()

  return (
    <div className="text-center py-5">
      <h1 className="display-6">Not allowed</h1>
      <p className="text-secondary">Your account doesn't have access to this page.</p>
      <Link className="btn btn-primary" to={user ? homePathFor(user.role) : '/'}>
        Go to my home
      </Link>
    </div>
  )
}