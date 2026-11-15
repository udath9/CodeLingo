import { useEffect, useRef } from 'react'

// The reward popup after a quiz or lesson: XP, level up, streak and new badges.
// Uses the browser's built-in <dialog>, which traps focus and closes with the Escape key.
// `rewards` is the "rewards" object from the API; `onClose` should clear it.
export default function RewardModal({ rewards, onClose }) {
  const dialogRef = useRef(null)
  const badges = rewards?.new_badges ?? []
  const show = Boolean(rewards) && (rewards.xp_gained > 0 || badges.length > 0)

  useEffect(() => {
    const dialog = dialogRef.current
    if (show && dialog && !dialog.open) dialog.showModal()
  }, [show])

  if (!show) return null

  return (
    <dialog
      ref={dialogRef}
      className="reward-dialog on-dark"
      aria-labelledby="reward-title"
      onClose={onClose}
      onClick={(event) => {
        if (event.target === dialogRef.current) dialogRef.current.close() // a click on the backdrop
      }}
    >
      <div className="reward-body">
        <p className="tech-label mb-2">REWARD // TRANSMISSION RECEIVED</p>
        <h2 id="reward-title" className="visually-hidden">
          Rewards earned
        </h2>

        {rewards.xp_gained > 0 && (
          <div className="reward-xp-row">
            <span className="reward-xp">+{rewards.xp_gained}</span>
            <span className="reward-unit">XP</span>
          </div>
        )}

        {rewards.leveled_up && <p className="reward-banner">▲ LEVEL UP: LVL {rewards.level}</p>}

        {rewards.events.length > 0 && (
          <ul className="reward-events">
            {rewards.events.map((event, index) => (
              <li key={`${event.type}-${index}`}>
                <span>{event.label}</span>
                <span>+{event.xp}</span>
              </li>
            ))}
          </ul>
        )}

        {rewards.streak.increased && (
          <p className="reward-streak">
            STREAK: {rewards.streak.current} DAY{rewards.streak.current === 1 ? '' : 'S'}
          </p>
        )}

        {badges.length > 0 && (
          <>
            <p className="tech-label mt-3 mb-2">NEW BADGES</p>
            <ul className="reward-badges">
              {badges.map((badge) => (
                <li key={badge.id}>
                  <span className="reward-badge-icon" aria-hidden="true">
                    {badge.icon}
                  </span>
                  <span>
                    <strong>{badge.name}</strong>
                    <br />
                    <span className="small">{badge.description}</span>
                  </span>
                  <span className="tag tag--lime">+{badge.xp_bonus}</span>
                </li>
              ))}
            </ul>
          </>
        )}

        <button type="button" className="btn btn-primary btn-lg w-100 mt-4" onClick={() => dialogRef.current.close()}>
          Continue
        </button>
      </div>
    </dialog>
  )
}