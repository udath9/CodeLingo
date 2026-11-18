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
export const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

// Takes a quiz. The right answers are discovered by submitting an empty attempt first
// (the server reveals them after a submit). wrongFirst answers the first question wrongly on purpose.
export async function takeQuiz(client, quizId, { wrongFirst = false } = {}) {
  const quiz = (await client.call('GET', `/quizzes/${quizId}`)).json.data
  const reveal = (await client.call('POST', `/quizzes/${quizId}/submit`, { answers: {} })).json.data.results

  const answers = {}
  for (const question of quiz.questions) {
    const row = reveal.find((r) => r.question_id === question.id)
    if (question.type === 'mcq_single') answers[question.id] = row.correct_option_ids[0]
    else if (question.type === 'mcq_multi') answers[question.id] = row.correct_option_ids
    else answers[question.id] = row.accepted_answers[0]
  }

  if (wrongFirst) {
    const first = quiz.questions[0]
    if (first.type === 'mcq_single') answers[first.id] = first.options.find((o) => o.id !== answers[first.id]).id
    else if (first.type === 'mcq_multi') answers[first.id] = []
    else answers[first.id] = 'definitely-wrong'
  }

  return client.call('POST', `/quizzes/${quizId}/submit`, { answers })
}