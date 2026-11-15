// The level progress bar. `xp` is the "xp" object from GET /progress.
export default function XpBar({ xp }) {
  const percent = Math.min(100, Math.round((xp.into_level / xp.for_next_level) * 100))

  return (
    <div>
      <div className="d-flex justify-content-between tech-label mb-1">
        <span>LVL {String(xp.level).padStart(2, '0')}</span>
        <span>
          {xp.into_level} / {xp.for_next_level} XP
        </span>
      </div>
      <div
        className="xpbar"
        role="progressbar"
        aria-label={`Level ${xp.level} progress`}
        aria-valuenow={percent}
        aria-valuemin="0"
        aria-valuemax="100"
      >
        <div className="xpbar-fill" style={{ width: `${percent}%` }} />
      </div>
    </div>
  )
}