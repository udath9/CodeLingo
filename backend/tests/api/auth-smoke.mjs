// Smoke test for the auth API. Apache and MySQL must be running.
// Run from the repo root:  node backend/tests/api/auth-smoke.mjs
import { Client, check, finish } from './lib.mjs'

async function main() {
  const stamp = Date.now()
  const email = `smoke${stamp}@example.com`
  const password = 'Smoke-Test-123'

  console.log('Anonymous visitor')
  const anon = new Client()
  let r = await anon.call('GET', '/auth/me')
  check('GET /auth/me without login is 401', r.status === 401)
  r = await anon.call('POST', '/auth/login', { email: 'a@b.co', password: 'x' }, { csrf: false })
  check('POST without X-Requested-With is rejected (403)', r.status === 403)

  console.log('Registration')
  const user = new Client()
  r = await user.call('POST', '/auth/register', {
    name: 'Smoke Tester',
    display_name: `smoke${stamp}`,
    email,
    password,
  })
  check('register returns 201', r.status === 201, JSON.stringify(r.json))
  check('new account is a learner', r.json?.data?.user?.role === 'learner')
  check('response never contains a password hash', !JSON.stringify(r.json).includes('password_hash'))
  r = await user.call('GET', '/auth/me')
  check('registered user is logged in (/auth/me 200)', r.status === 200 && r.json?.data?.user?.email === email)

  r = await new Client().call('POST', '/auth/register', {
    name: 'Dup',
    display_name: `dup${stamp}`,
    email,
    password,
  })
  check('duplicate email is rejected (422 + email error)', r.status === 422 && !!r.json?.error?.fields?.email)

  r = await new Client().call('POST', '/auth/register', {
    name: 'Weak',
    display_name: `weak${stamp}`,
    email: `weak${stamp}@example.com`,
    password: 'short',
  })
  check('weak password is rejected (422 + password error)', r.status === 422 && !!r.json?.error?.fields?.password)

  console.log('Logout and login')
  r = await user.call('POST', '/auth/logout')
  check('logout returns 200', r.status === 200)
  r = await user.call('GET', '/auth/me')
  check('after logout /auth/me is 401', r.status === 401)

  const wrongPassword = await user.call('POST', '/auth/login', { email, password: 'wrong-password' })
  check('wrong password gives 401', wrongPassword.status === 401)
  r = await user.call('POST', '/auth/login', { email: `nobody${stamp}@example.com`, password: 'wrong-password' })
  check(
    'unknown email gives the same generic message',
    r.status === 401 && r.json?.error?.message === wrongPassword.json?.error?.message
  )

  r = await user.call('POST', '/auth/login', { email, password })
  check('correct password logs in (200)', r.status === 200)
  r = await user.call('GET', '/auth/me')
  check('/auth/me works after login', r.status === 200)

  console.log('Roles')
  r = await user.call('GET', '/admin/stats')
  check('learner cannot open /admin/stats (403)', r.status === 403)

  const instructor = new Client()
  await instructor.call('POST', '/auth/login', { email: 'instructor@codelingo.local', password: 'CodeLingo-dev-1' })
  r = await instructor.call('GET', '/admin/stats')
  check('instructor cannot open /admin/stats (403)', r.status === 403)

  const admin = new Client()
  await admin.call('POST', '/auth/login', { email: 'admin@codelingo.local', password: 'CodeLingo-dev-1' })
  r = await admin.call('GET', '/admin/stats')
  check('admin can open /admin/stats (200)', r.status === 200)

  console.log('Login throttling')
  const victim = `lock${stamp}@example.com`
  const attacker = new Client()
  let last = null
  for (let i = 0; i < 6; i++) {
    last = await attacker.call('POST', '/auth/login', { email: victim, password: 'nope-nope' })
  }
  check('6th wrong attempt is blocked (429)', last.status === 429, `got ${last.status}`)

  finish()
}

main().catch((err) => {
  console.error('Could not run the smoke test. Is Apache running?', err.message)
  process.exit(1)
})