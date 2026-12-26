import { useState } from 'react'
import { useAuth } from '../../context/AuthContext.jsx'
import AdminAchievementsTab from './AdminAchievementsTab.jsx'
import AdminStatsTab from './AdminStatsTab.jsx'
import AdminUsersTab from './AdminUsersTab.jsx'

const TABS = [
  { id: 'stats', label: 'Overview' },
  { id: 'users', label: 'Users' },
  { id: 'achievements', label: 'Achievements' },
]

export default function AdminHome() {
  const { user } = useAuth()
  const [tab, setTab] = useState('stats')

  return (
    <>
      <div className="page-head">
        <div>
          <p className="tech-label mb-1">ADMIN CONSOLE // {user.display_name}</p>
          <h1>Platform control</h1>
        </div>

        <div className="seg" role="group" aria-label="Admin sections">
          {TABS.map((t) => (
            <button
              key={t.id}
              type="button"
              aria-pressed={tab === t.id}
              onClick={() => setTab(t.id)}
            >
              {t.label}
            </button>
          ))}
        </div>
      </div>

      {tab === 'stats' && <AdminStatsTab />}
      {tab === 'users' && <AdminUsersTab />}
      {tab === 'achievements' && <AdminAchievementsTab />}
    </>
  )
}