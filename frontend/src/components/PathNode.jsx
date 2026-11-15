import { Link } from 'react-router-dom'

// One lesson on the path map. Completed and available lessons are links; locked ones are not.
export default function PathNode({ lesson }) {
  const label = `Lesson ${lesson.order_no}: ${lesson.title} (${lesson.status})`

  let symbol = String(lesson.order_no)
  if (lesson.status === 'completed') symbol = '✔'
  if (lesson.status === 'locked') symbol = '🔒'

  return (
    <li className="path-step">
      {lesson.status === 'locked' ? (
        <span className="path-node path-node--locked" role="img" aria-label={label}>
          {symbol}
        </span>
      ) : (
        <Link className={`path-node path-node--${lesson.status}`} to={`/lessons/${lesson.id}`} aria-label={label}>
          {symbol}
        </Link>
      )}
      <div className="path-label">
        <span className="tech-label">L-{String(lesson.order_no).padStart(2, '0')}</span>
        <span className="path-title">{lesson.title}</span>
      </div>
    </li>
  )
}