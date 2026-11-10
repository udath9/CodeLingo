// A labelled input with an optional hint and an error message (accessible: label, aria-*).
export default function FormField({ id, label, error, hint, ...inputProps }) {
  const errorId = `${id}-error`
  const hintId = `${id}-hint`

  let describedBy
  if (error) describedBy = errorId
  else if (hint) describedBy = hintId

  return (
    <div className="mb-3">
      <label htmlFor={id} className="form-label">
        {label}
      </label>
      <input
        id={id}
        name={id}
        className={`form-control${error ? ' is-invalid' : ''}`}
        aria-invalid={error ? 'true' : undefined}
        aria-describedby={describedBy}
        {...inputProps}
      />
      {error && (
        <div id={errorId} className="invalid-feedback">
          {error}
        </div>
      )}
      {hint && !error && (
        <div id={hintId} className="form-text">
          {hint}
        </div>
      )}
    </div>
  )
}