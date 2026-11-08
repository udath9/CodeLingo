// Talks to the PHP API and unwraps the { ok, data, error } envelope.
// Resolves with `data` on success; throws an Error on failure.
export async function apiFetch(path, options = {}) {
  const method = (options.method || 'GET').toUpperCase()
  const headers = { Accept: 'application/json', ...(options.headers || {}) }

  // State-changing requests carry the extra CSRF-protection headers (spec section 4).
  if (method !== 'GET') {
    headers['Content-Type'] = 'application/json'
    headers['X-Requested-With'] = 'XMLHttpRequest'
  }

  const response = await fetch(`/api${path}`, {
    method,
    headers,
    credentials: 'same-origin',
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
  })

  let payload
  try {
    payload = await response.json()
  } catch {
    throw new Error('The server sent an unexpected response.')
  }

  if (!payload.ok) {
    const error = new Error(payload.error?.message || 'Request failed.')
    error.code = payload.error?.code
    error.fields = payload.error?.fields
    error.status = response.status
    throw error
  }

  return payload.data
}