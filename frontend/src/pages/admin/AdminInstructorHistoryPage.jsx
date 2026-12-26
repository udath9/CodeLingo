export default function AdminInstructorHistoryPage() {
  return (
    <>
      <div className="page-head">
        <div>
          <p className="tech-label mb-1">03 // ADMIN CONSOLE — AUDIT LOG</p>
          <h1>Instructor history</h1>
        </div>
        <span className="tag">PLANNED</span>
      </div>

      <section className="panel">
        <p className="tech-label mb-2">ACTIVITY FEED // COMING IN A LATER PHASE</p>
        <h2 className="h4 mb-2">Instructor actions will appear here</h2>
        <p className="text-secondary mb-3">
          Once the instructor content management tools are added, this page will track what
          instructors create, edit, and publish across the platform.
        </p>

        <ul className="history">
          <li>
            <span className="grow">Learning paths &amp; lessons created or updated</span>
            <span className="tag">PENDING</span>
          </li>
          <li>
            <span className="grow">Quizzes, questions &amp; coding exercises published</span>
            <span className="tag">PENDING</span>
          </li>
          <li>
            <span className="grow">AI test-case generation &amp; approvals</span>
            <span className="tag">PENDING</span>
          </li>
        </ul>
      </section>
    </>
  )
}