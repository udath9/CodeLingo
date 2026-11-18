const STATUS = {
  passed: 'PASS',
  wrong_answer: 'WRONG ANSWER',
  runtime_error: 'RUNTIME ERROR',
  timeout: 'TIME LIMIT',
  compile_error: 'COMPILE ERROR',
}

// Splits output into lines, ignoring line-ending style and spaces at the ends of lines.
function toLines(text) {
  return text
    .replace(/\r\n?/g, '\n')
    .replace(/\n+$/, '')
    .split('\n')
    .map((line) => line.replace(/\s+$/, ''))
}

// Expected and actual output side by side; lines that differ are highlighted.
function DiffTable({ expected, actual }) {
  const left = toLines(expected)
  const right = actual.trim() === '' ? [] : toLines(actual)
  const count = Math.max(left.length, right.length)
  const rows = Array.from({ length: count }, (_, i) => ({
    expected: left[i] ?? '',
    actual: right[i] ?? '',
    same: left[i] === right[i],
  }))

  return (
    <div className="diff-wrap">
      <table className="diff-table">
        <thead>
          <tr>
            <th scope="col">#</th>
            <th scope="col">Expected</th>
            <th scope="col">Your output</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row, i) => (
            <tr key={i} className={row.same ? '' : 'is-bad'}>
              <td>{i + 1}</td>
              <td>{row.expected}</td>
              <td>{row.actual}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {right.length === 0 && <p className="tech-label mt-2 mb-0">YOUR PROGRAM PRINTED NOTHING.</p>}
    </div>
  )
}

function ResultRow({ row, index }) {
  const number = index + 1

  // Hidden tests: only pass or fail and a label. Their input and output are never sent.
  if (row.hidden) {
    const category = row.category ? ` · ${row.category.toUpperCase()}` : ''
    return (
      <li className={`result-row ${row.passed ? 'is-pass' : 'is-fail'}`}>
        <div className="result-head">
          <span className="tech-label">
            TEST {number} · HIDDEN{category}
          </span>
          <span className={`tag ${row.passed ? 'tag--lime' : ''}`}>{row.passed ? 'PASS' : 'FAIL'}</span>
        </div>
      </li>
    )
  }

  return (
    <li className={`result-row ${row.passed ? 'is-pass' : 'is-fail'}`}>
      <details open={!row.passed}>
        <summary className="result-head">
          <span className="tech-label">TEST {number} · EXAMPLE</span>
          <span className={`tag ${row.passed ? 'tag--lime' : ''}`}>{STATUS[row.status] ?? row.status}</span>
          {row.time_ms != null && <span className="tech-label">{row.time_ms} MS</span>}
        </summary>
        <div className="result-body">
          <p className="tech-label mb-1">INPUT</p>
          <pre className="result-pre">{row.stdin === '' ? '(none)' : row.stdin}</pre>
          <DiffTable expected={row.expected_stdout} actual={row.actual_stdout} />
          {row.stderr && row.status !== 'compile_error' && (
            <>
              <p className="tech-label mt-3 mb-1">ERROR OUTPUT</p>
              <pre className="result-pre result-pre--error">{row.stderr}</pre>
            </>
          )}
        </div>
      </details>
    </li>
  )
}

// `view` = { kind: 'run' | 'submit', passed, testsPassed, testsTotal, compileError, results }
export default function ResultsPanel({ view, busy }) {
  if (busy) {
    return (
      <div className="panel" aria-live="polite">
        <div className="d-flex align-items-center gap-3">
          <div className="spinner-border spinner-border-sm" role="status" aria-hidden="true" />
          <span className="fw-semibold">{busy === 'run' ? 'Running your code…' : 'Grading your code…'}</span>
        </div>
      </div>
    )
  }

  if (!view) {
    return (
      <div className="panel">
        <p className="tech-label mb-1">RESULTS // STANDBY</p>
        <p className="mb-0 text-secondary">
          Press <strong>Run</strong> to try your code on the example tests, or <strong>Submit</strong> to be graded on
          all the tests, including the hidden ones.
        </p>
      </div>
    )
  }

  const headline = view.compileError
    ? 'Compile error'
    : view.passed
      ? 'All tests passed'
      : `${view.testsPassed} / ${view.testsTotal} tests passed`

  return (
    <section className={`panel ${view.passed ? 'panel--lime' : ''}`} aria-live="polite">
      <p className="tech-label mb-1">{view.kind === 'run' ? 'RUN // EXAMPLE TESTS ONLY' : 'SUBMISSION // ALL TESTS'}</p>
      <h2 className="h3 mb-2">{headline}</h2>

      {view.compileError && (
        <>
          <p className="mb-1">Your code did not compile. Fix this and try again:</p>
          <pre className="result-pre result-pre--error">{view.compileError}</pre>
        </>
      )}

      {view.kind === 'run' && view.passed && (
        <p className="fw-semibold">Nice! Now press Submit to be graded on the hidden tests too.</p>
      )}

      <ul className="result-list">
        {view.results.map((row, index) => (
          <ResultRow key={row.test_id ?? `hidden-${index}`} row={row} index={index} />
        ))}
      </ul>
    </section>
  )
}