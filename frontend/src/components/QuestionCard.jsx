import MarkdownContent from './MarkdownContent.jsx'

// What "nothing answered yet" looks like for each question type.
export function emptyAnswer(type) {
  if (type === 'mcq_single') return null
  if (type === 'mcq_multi') return []
  return ''
}

// Has the learner entered something we can check?
export function hasAnswer(type, value) {
  if (type === 'mcq_single') return value !== null
  if (type === 'mcq_multi') return Array.isArray(value) && value.length > 0
  return typeof value === 'string' && value.trim() !== ''
}

function optionClass(selected, disabled) {
  let className = 'quiz-option'
  if (selected) className += ' quiz-option--selected'
  if (disabled) className += ' quiz-option--disabled'
  return className
}

// Shows one question and its answer inputs. The parent owns the answer (value / onChange).
export default function QuestionCard({ question, value, onChange, disabled }) {
  const { id, type, prompt_md: prompt, code_snippet: snippet, options } = question
  const promptId = `question-${id}-prompt`

  return (
    <div className="mb-3">
      <div id={promptId}>
        <MarkdownContent>{prompt}</MarkdownContent>
      </div>

      {snippet && (
        <pre className="quiz-code">
          <code>{snippet}</code>
        </pre>
      )}

      {type === 'mcq_single' && (
        <div role="radiogroup" aria-labelledby={promptId}>
          {options.map((option) => (
            <label key={option.id} className={optionClass(value === option.id, disabled)}>
              <input
                type="radio"
                name={`question-${id}`}
                checked={value === option.id}
                disabled={disabled}
                onChange={() => onChange(option.id)}
              />
              <span>{option.text}</span>
            </label>
          ))}
        </div>
      )}

      {type === 'mcq_multi' && (
        <div role="group" aria-labelledby={promptId}>
          <p className="small text-secondary mb-2">Select all that apply.</p>
          {options.map((option) => {
            const selected = value.includes(option.id)
            return (
              <label key={option.id} className={optionClass(selected, disabled)}>
                <input
                  type="checkbox"
                  checked={selected}
                  disabled={disabled}
                  onChange={() =>
                    onChange(selected ? value.filter((x) => x !== option.id) : [...value, option.id])
                  }
                />
                <span>{option.text}</span>
              </label>
            )
          })}
        </div>
      )}

      {type === 'fill_blank' && (
        <input
          type="text"
          className="form-control form-control-lg quiz-mono"
          aria-labelledby={promptId}
          placeholder="Type your answer"
          maxLength={500}
          autoComplete="off"
          autoCapitalize="off"
          spellCheck={false}
          value={value}
          disabled={disabled}
          onChange={(event) => onChange(event.target.value)}
        />
      )}

      {type === 'output_prediction' && (
        <>
          <p className="small text-secondary mb-2">Type the exact output of the code.</p>
          <textarea
            className="form-control form-control-lg quiz-mono"
            aria-labelledby={promptId}
            rows={3}
            maxLength={500}
            autoComplete="off"
            autoCapitalize="off"
            spellCheck={false}
            value={value}
            disabled={disabled}
            onChange={(event) => onChange(event.target.value)}
          />
        </>
      )}
    </div>
  )
}