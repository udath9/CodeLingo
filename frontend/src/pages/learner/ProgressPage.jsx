import { Link } from 'react-router-dom'
import PageSpinner from '../../components/PageSpinner.jsx'
import StreakCalendar from '../../components/StreakCalendar.jsx'
import XpBar from '../../components/XpBar.jsx'
import { useProgress } from '../../context/ProgressContext.jsx'

export default function ProgressPage() {
  const { data, status, error, refresh } = useProgress()

  if (!data && status !== 'error') return <PageSpinner />

  if (!data) {
    return (
      <>
        <div className="alert alert-danger" role="alert">
          Could not load your progress: {error}
        </div>
        <button className="btn btn-primary" onClick={refresh}>
          Try again
        </button>
      </>
    )
  }

  const { xp, streak, calendar, paths, quizzes, exercises, badges } = data

  return (
    <>
      <header className="page-head">
        <div>
          <p className="tech-label mb-1">PROGRESS // TELEMETRY</p>
          <h1>Your stats</h1>
        </div>
      </header>

      <section className="row g-4 mb-4">
        <div className="col-lg-7">
          <div className="panel panel--dark on-dark h-100">
            <p className="tech-label mb-1">TOTAL XP</p>
            <p className="big-number big-number--lime mb-3">{xp.total}</p>
            <XpBar xp={xp} />
          </div>
        </div>
        <div className="col-lg-5">
          <div className="panel panel--lime h-100">
            <p className="tech-label mb-1">CURRENT STREAK</p>
            <p className="big-number mb-2">{streak.current}</p>
            <p className="mb-1 fw-semibold">{streak.active_today ? 'Locked in for today' : 'Learn today to keep it alive'}</p>
            <p className="tech-label mb-0">LONGEST: {streak.longest} DAYS</p>
          </div>
        </div>
      </section>

      <section className="panel mb-4" aria-labelledby="calendar-heading">
        <h2 id="calendar-heading" className="h4 mb-3">
          Last 30 days
        </h2>
        <StreakCalendar days={calendar} />
      </section>

      <section className="row g-4 mb-4">
        <div className="col-lg-6">
          <div className="panel h-100">
            <h2 className="h4 mb-3">Learning paths</h2>
            {paths.length === 0 && <p className="text-secondary mb-0">No paths yet.</p>}
            {paths.map((path) => (
              <div key={path.id} className="mb-3">
                <div className="d-flex justify-content-between gap-2 mb-1">
                  <strong>{path.title}</strong>
                  <span className="tech-label">
                    {path.completed_count} / {path.lesson_count} LESSONS
                  </span>
                </div>
                <div
                  className="progress"
                  role="progressbar"
                  aria-label={`${path.title} progress`}
                  aria-valuenow={path.percent}
                  aria-valuemin="0"
                  aria-valuemax="100"
                >
                  <div className="progress-bar" style={{ width: `${path.percent}%` }} />
                </div>
              </div>
            ))}
          </div>
        </div>
        <div className="col-lg-6">
          <div className="panel h-100">
            <h2 className="h4 mb-3">Quizzes and exercises</h2>
            <p className="mb-1">
              <span className="big-number" style={{ fontSize: '3rem' }}>
                {quizzes.passed_count}
              </span>{' '}
              <span className="tech-label">QUIZZES PASSED · {quizzes.attempts} ATTEMPTS</span>
            </p>
            <p className="mb-0">
              <span className="big-number" style={{ fontSize: '3rem' }}>
                {exercises.passed_count}
              </span>{' '}
              <span className="tech-label">EXERCISES PASSED · {exercises.attempts} ATTEMPTS</span>
            </p>
          </div>
        </div>
      </section>

      <section className="panel mb-4" aria-labelledby="history-heading">
        <h2 id="history-heading" className="h4 mb-2">
          Quiz history
        </h2>
        {quizzes.recent.length === 0 ? (
          <p className="text-secondary mb-0">No quiz attempts yet. Finish a lesson and take its quiz!</p>
        ) : (
          <ul className="history">
            {quizzes.recent.map((attempt) => (
              <li key={`${attempt.quiz_id}-${attempt.submitted_at}`}>
                <span className="grow">
                  <Link to={`/lessons/${attempt.lesson_id}`}>{attempt.lesson_title}</Link>
                </span>
                <span className="tech-label">
                  {attempt.score}/{attempt.total} · {Math.round(attempt.percent)}%
                </span>
                <span className={`tag ${attempt.passed ? 'tag--lime' : ''}`}>{attempt.passed ? 'PASS' : 'RETRY'}</span>
                <span className="tech-label">
                  {new Date(attempt.submitted_at).toLocaleDateString(undefined, { day: '2-digit', month: 'short' })}
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section className="panel" aria-labelledby="badges-heading">
        <div className="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <h2 id="badges-heading" className="h4 mb-0">
            Badges
          </h2>
          <span className="tag tag--lime">
            {badges.earned_count} / {badges.total_count} EARNED
          </span>
        </div>
        {badges.recent.length === 0 ? (
          <p className="text-secondary">Complete a lesson to earn your first badge.</p>
        ) : (
          <ul className="history">
            {badges.recent.map((badge) => (
              <li key={badge.id}>
                <span aria-hidden="true" style={{ fontSize: '1.6rem' }}>
                  {badge.icon}
                </span>
                <span className="grow">{badge.name}</span>
                <span className="tech-label">
                  {new Date(badge.earned_at).toLocaleDateString(undefined, { day: '2-digit', month: 'short' })}
                </span>
              </li>
            ))}
          </ul>
        )}
        <Link className="btn btn-outline-primary btn-sm mt-2" to="/achievements">
          All badges
        </Link>
      </section>
    </>
  )
}