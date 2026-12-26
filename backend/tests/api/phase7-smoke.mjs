// Smoke test for Phase 7: Profile management + Admin dashboard API.
// Run from the repo root:  node backend/tests/api/phase7-smoke.mjs
import { Client, check, finish } from './lib.mjs'

async function main() {
  const stamp = Date.now()

  // Create two test learners: one to test profile self-service, one for admin actions.
  const learner = new Client()
  const email1 = `prof${stamp}@example.com`
  let r = await learner.call('POST', '/auth/register', {
    name: 'Profile Tester',
    display_name: `prof${stamp}`,
    email: email1,
    password: 'Old-Password-1',
  })
  check('registered learner 1', r.status === 201, JSON.stringify(r.json))
  const user1 = r.json?.data?.user
  check('show_on_leaderboard defaults to true', user1?.show_on_leaderboard === true)

  console.log('Profile update')
  r = await learner.call('PUT', '/profile', {
    name: 'Updated Name',
    display_name: `prof_new_${stamp}`,
    timezone: 'UTC',
    show_on_leaderboard: false,
  })
  check('PUT /profile succeeds (200)', r.status === 200, JSON.stringify(r.json))
  check(
    'profile fields updated',
    r.json?.data?.user?.name === 'Updated Name' &&
      r.json?.data?.user?.display_name === `prof_new_${stamp}` &&
      r.json?.data?.user?.timezone === 'UTC' &&
      r.json?.data?.user?.show_on_leaderboard === false
  )

  r = await learner.call('PUT', '/profile', {
    name: 'Updated Name',
    display_name: 'admin', // already taken by seeded admin
    timezone: 'UTC',
    show_on_leaderboard: false,
  })
  check('duplicate display_name rejected (422)', r.status === 422 && !!r.json?.error?.fields?.display_name)

  console.log('Password change')
  r = await learner.call('PUT', '/profile/password', {
    current_password: 'Wrong-Password',
    new_password: 'New-Password-2',
  })
  check('wrong current password rejected (422)', r.status === 422 && !!r.json?.error?.fields?.current_password)

  r = await learner.call('PUT', '/profile/password', {
    current_password: 'Old-Password-1',
    new_password: 'New-Password-2',
  })
  check('valid password change succeeds (200)', r.status === 200)

  await learner.call('POST', '/auth/logout')
  r = await learner.call('POST', '/auth/login', { email: email1, password: 'Old-Password-1' })
  check('old password no longer works (401)', r.status === 401)
  r = await learner.call('POST', '/auth/login', { email: email1, password: 'New-Password-2' })
  check('new password logs in (200)', r.status === 200)

  console.log('Self-delete account')
  r = await learner.call('DELETE', '/profile', { password: 'Wrong-Password' })
  check('delete with wrong password rejected (422)', r.status === 422)
  r = await learner.call('DELETE', '/profile', { password: 'New-Password-2' })
  check('delete own account succeeds (200)', r.status === 200)
  r = await learner.call('GET', '/auth/me')
  check('after self-delete, /auth/me is 401', r.status === 401)
  r = await learner.call('POST', '/auth/login', { email: email1, password: 'New-Password-2' })
  check('deleted account cannot log in (401)', r.status === 401)

  console.log('Admin authorization')
  const victim = new Client()
  const email2 = `target${stamp}@example.com`
  r = await victim.call('POST', '/auth/register', {
    name: 'Target Learner',
    display_name: `target${stamp}`,
    email: email2,
    password: 'Target-Pass-1',
  })
  const victimId = r.json?.data?.user?.id
  check('registered learner 2 for admin tests', r.status === 201 && typeof victimId === 'number')

  r = await victim.call('GET', '/admin/users')
  check('learner blocked from GET /admin/users (403)', r.status === 403)
  r = await victim.call('GET', '/admin/achievements')
  check('learner blocked from GET /admin/achievements (403)', r.status === 403)

  console.log('Admin stats and users')
  const admin = new Client()
  r = await admin.call('POST', '/auth/login', { email: 'admin@codelingo.local', password: 'CodeLingo-dev-1' })
  check('admin logged in (200)', r.status === 200)
  const adminId = r.json?.data?.user?.id

  r = await admin.call('GET', '/admin/stats')
  check(
    'GET /admin/stats returns users, learning and ai blocks',
    r.status === 200 &&
      typeof r.json?.data?.users?.total === 'number' &&
      typeof r.json?.data?.learning?.lessons_published === 'number' &&
      typeof r.json?.data?.ai?.total_calls === 'number',
    JSON.stringify(r.json)
  )

  r = await admin.call('GET', `/admin/users?search=target${stamp}&role=learner`)
  check(
    'GET /admin/users searches and filters',
    r.status === 200 && r.json?.data?.users?.length === 1 && r.json.data.users[0].id === victimId,
    JSON.stringify(r.json)
  )
  check('admin user list never leaks password_hash', !JSON.stringify(r.json).includes('password_hash'))

  r = await admin.call('PUT', `/admin/users/${adminId}`, { role: 'learner' })
  check('admin cannot demote self (409)', r.status === 409)
  r = await admin.call('PUT', `/admin/users/${adminId}`, { status: 'suspended' })
  check('admin cannot suspend self (409)', r.status === 409)
  r = await admin.call('DELETE', `/admin/users/${adminId}`)
  check('admin cannot delete self (409)', r.status === 409)

  r = await admin.call('PUT', `/admin/users/${victimId}`, { role: 'instructor', status: 'active' })
  check('admin promotes learner to instructor (200)', r.status === 200 && r.json?.data?.user?.role === 'instructor')

  r = await admin.call('PUT', `/admin/users/${victimId}`, { status: 'suspended' })
  check('admin suspends user (200)', r.status === 200 && r.json?.data?.user?.status === 'suspended')
  r = await victim.call('GET', '/auth/me')
  check('suspended user is kicked out immediately (403)', r.status === 403)

  r = await admin.call('DELETE', `/admin/users/${victimId}`)
  check('admin deletes user (200)', r.status === 200)
  r = await admin.call('GET', `/admin/users?search=target${stamp}`)
  check('deleted user no longer appears in search', r.status === 200 && r.json?.data?.users?.length === 0)

  console.log('Admin achievements CRUD')
  r = await admin.call('GET', '/admin/achievements')
  check(
    'GET /admin/achievements returns seeded badges + criteria_types',
    r.status === 200 && r.json?.data?.achievements?.length >= 11 && r.json?.data?.criteria_types?.length >= 8
  )

  const badgeName = `Test Badge ${stamp}`
  r = await admin.call('POST', '/admin/achievements', {
    name: badgeName,
    description: 'Earned during automated smoke testing.',
    icon: '🧪',
    criteria_type: 'lessons_completed',
    criteria_value: 2,
    xp_bonus: 15,
  })
  const badgeId = r.json?.data?.achievement?.id
  check('POST /admin/achievements creates badge (201)', r.status === 201 && typeof badgeId === 'number', JSON.stringify(r.json))

  r = await admin.call('POST', '/admin/achievements', {
    name: badgeName,
    description: 'Duplicate name should fail.',
    icon: '🧪',
    criteria_type: 'lessons_completed',
    criteria_value: 2,
    xp_bonus: 15,
  })
  check('duplicate achievement name rejected (422)', r.status === 422 && !!r.json?.error?.fields?.name)

  r = await admin.call('PUT', `/admin/achievements/${badgeId}`, {
    name: badgeName,
    description: 'Updated description for smoke test.',
    icon: '🏅',
    criteria_type: 'level',
    criteria_value: 3,
    xp_bonus: 25,
  })
  check(
    'PUT /admin/achievements/{id} updates badge (200)',
    r.status === 200 && r.json?.data?.achievement?.xp_bonus === 25 && r.json?.data?.achievement?.criteria_type === 'level'
  )

  r = await admin.call('DELETE', `/admin/achievements/${badgeId}`)
  check('DELETE /admin/achievements/{id} deletes badge (200)', r.status === 200)

  console.log('Ping routes removed')
  r = await admin.call('GET', '/admin/ping')
  check('old /admin/ping is 404', r.status === 404)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})