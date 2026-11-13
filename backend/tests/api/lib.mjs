// Shared helpers for the API smoke tests (Apache and MySQL must be running).
export const BASE = process.env.API_BASE || 'http://127.0.0.1:8088/api'

let passed = 0
let failed = 0

export function check(name, condition, detail = '') {
  if (condition) {
    passed++
    console.log(`  PASS  ${name}`)
  } else {
    failed++
    console.log(`  FAIL  ${name} ${detail}`)
  }
}

export function finish() {
  console.log(`\n${passed} passed, ${failed} failed`)
  process.exit(failed === 0 ? 0 : 1)
}

// A tiny HTTP client that remembers cookies, like one browser tab.
export class Client {
  jar = {}

  async call(method, path, body, { csrf = true } = {}) {
    const headers = { Accept: 'application/json' }
    if (method !== 'GET') {
      headers['Content-Type'] = 'application/json'
      if (csrf) headers['X-Requested-With'] = 'XMLHttpRequest'
    }
    const cookie = Object.entries(this.jar).map(([k, v]) => `${k}=${v}`).join('; ')
    if (cookie) headers.Cookie = cookie

    const res = await fetch(BASE + path, {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
    })

    for (const line of res.headers.getSetCookie()) {
      const [pair, ...attrs] = line.split(';')
      const i = pair.indexOf('=')
      const name = pair.slice(0, i)
      const value = pair.slice(i + 1)
      const expired = attrs.some((a) => a.trim().toLowerCase() === 'max-age=0')
      if (expired) delete this.jar[name]
      else this.jar[name] = value
    }

    let json = null
    try {
      json = await res.json()
    } catch {
      // not JSON
    }
    return { status: res.status, json }
  }
}