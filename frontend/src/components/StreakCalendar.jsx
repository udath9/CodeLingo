// The last 30 days as a grid. Lime = XP earned that day; the outlined cell is today.
export default function StreakCalendar({ days }) {
  const activeCount = days.filter((day) => day.active).length

  return (
    <div>
      <div
        className="streak-grid"
        role="img"
        aria-label={`Activity in the last ${days.length} days: ${activeCount} active days`}
      >
        {days.map((day, index) => (
          <span
            key={day.date}
            className={`streak-cell${day.active ? ' is-active' : ''}${index === days.length - 1 ? ' is-today' : ''}`}
            title={`${day.date}: ${day.xp} XP`}
          />
        ))}
      </div>
      <p className="tech-label mt-2 mb-0">
        {activeCount} / {days.length} DAYS ACTIVE
      </p>
    </div>
  )
}