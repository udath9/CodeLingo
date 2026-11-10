// Where each role lands after logging in.
export function homePathFor(role) {
  if (role === 'admin') return '/admin'
  if (role === 'instructor') return '/instructor'
  return '/learn'
}