// One badge: lime when earned, grey with a progress bar while locked.
export default function BadgeTile({ badge }) {
  const { earned, progress } = badge
  const percent = Math.round((progress.current / progress.target) * 100)

  return (
    <li className={`badge-tile${earned ? ' is-earned' : ''}`}>
      <div className="badge-icon" aria-hidden="true">
        {earned ? badge.icon : '🔒'}
      </div>
      <h3>{badge.name}</h3>
      <p className="small">{badge.description}</p>

      {earned ? (
        <span className="tag tag--dark align-self-start">
          EARNED {new Date(badge.earned_at).toLocaleDateString(undefined, { day: '2-digit', month: 'short' })}
        </span>
      ) : (
        <>
          <div
            className="mini-bar"
            role="progressbar"
            aria-label={`${badge.name} progress`}
            aria-valuenow={progress.current}
            aria-valuemin="0"
            aria-valuemax={progress.target}
          >
            <span style={{ width: `${percent}%` }} />
          </div>
          <span className="tech-label">
            {progress.current} / {progress.target}
          </span>
        </>
      )}

      <span className="tech-label">+{badge.xp_bonus} XP BONUS</span>
    </li>
  )
}