import { useEffect, useState } from 'react'
import { getHints, requestHint } from '../api/hints.js'
import MarkdownContent from './MarkdownContent.jsx'

const LEVEL_NAMES = { 1: 'NUDGE', 2: 'EXPLANATION', 3: 'OUTLINE' }

// AI hints for the last FAILED submission. `attemptId` is that submission (null until the learner submits).
export default function HintPanel({ exerciseId, attemptId, xpReward, passed }) {
  const [state, setState] = useState({ hints: [], used: 0, left: 5, xpNow: xpReward, cost: 5 })
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let cancelled = false

    getHints(exerciseId)
      .then((data) => {
        if (cancelled) return
        setState({
          hints: data.hints,
          used: data.hints_used,
          left: data.hints_left_today,
          xpNow: data.xp_if_passed_now,
          cost: data.cost_per_hint,
        })
      })
      .catch(() => {
        /* the panel still works without the history */
      })

    return () => {
      cancelled = true
    }
  }, [exerciseId])

  const highest = state.hints.reduce((max, hint) => Math.max(max, hint.level), 0)
  const nextLevel = Math.min(3, highest + 1)

  async function ask() {
    setBusy(true)
    setError('')

    try {
      const data = await requestHint(attemptId, nextLevel)
      setState((current) => ({
        hints: [...current.hints.filter((hint) => hint.level !== data.hint.level), data.hint].sort((a, b) => a.level - b.level),
        used: data.hints_used,
        left: data.hints_left_today,
        xpNow: data.xp_if_passed_now,
        cost: data.cost_per_hint,
      }))
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  let action = null
  if (passed) {
    action = <p className="mb-0 text-secondary">You passed this exercise, so you don't need hints. 🎉</p>
  } else if (!attemptId) {
    action = <p className="mb-0 text-secondary">Press <strong>Submit</strong> first. Hints are based on your last graded submission.</p>
  } else if (state.left <= 0) {
    action = <p className="mb-0 fw-semibold">You have used all of today's hints for this exercise. Try again tomorrow.</p>
  } else {
        action = (
      <>
        <button type="button" className="btn btn-primary" onClick={ask} disabled={busy}>
          {busy ? 'Thinking…' : `Get hint ${nextLevel} (−${state.cost} XP)`}
        </button>
        {busy && (
          <p className="tech-label mt-2 mb-0" aria-live="polite">
            THE AI TUTOR IS WRITING YOUR HINT. THIS CAN TAKE UP TO 20 SECONDS.
          </p>
        )}
      </>
    )
  }

  return (
    <section className="panel hint-panel" aria-labelledby="hint-heading">
      <p className="tech-label mb-1">AI TUTOR // HINTS</p>
      <h2 id="hint-heading" className="h4">
        Stuck? Ask for a hint
      </h2>
      <p className="small mb-3">
        Each hint takes {state.cost} XP off this exercise (never below 5). XP if you pass now: <strong>{state.xpNow}</strong> of {xpReward}.{' '}
        {state.left} hint{state.left === 1 ? '' : 's'} left today.
      </p>

      {state.hints.length > 0 && (
        <ol className="hint-list">
          {state.hints.map((hint) => (
            <li key={hint.level} className="hint-card">
              <div className="hint-head">
                <span className="tag tag--lime">HINT {hint.level}</span>
                <span className="tech-label">{LEVEL_NAMES[hint.level]}</span>
                {hint.source === 'fallback' && <span className="tag">GENERAL TIP</span>}
              </div>
              <MarkdownContent>{hint.text}</MarkdownContent>
              {hint.concept_to_review && <p className="tech-label mt-2 mb-0">REVIEW: {hint.concept_to_review}</p>}
            </li>
          ))}
        </ol>
      )}

      {error && (
        <div className="alert alert-danger" role="alert">
          {error}
        </div>
      )}

      {action}

      <p className="tech-label mt-3 mb-0">
        HINTS ARE WRITTEN BY AN AI (GOOGLE Gemini OR NVIDIA Nemotron) AND CAN BE WRONG. YOUR CODE FOR THIS EXERCISE IS SENT TO IT. YOUR NAME AND EMAIL ARE NOT.
      </p>
    </section>
  )
}