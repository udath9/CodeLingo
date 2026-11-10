import { Link } from 'react-router-dom'

export default function NotFoundPage() {
  return (
    <div className="text-center py-5">
      <h1 className="display-6">Page not found</h1>
      <p className="text-secondary">We couldn't find what you were looking for.</p>
      <Link className="btn btn-primary" to="/">
        Back to the start
      </Link>
    </div>
  )
}