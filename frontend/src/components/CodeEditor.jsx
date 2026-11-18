import { java } from '@codemirror/lang-java'
import { EditorView } from '@codemirror/view'
import CodeMirror from '@uiw/react-codemirror'
import { neonTheme } from './neonTheme.js'

// Lets screen readers announce what the box is.
const label = EditorView.contentAttributes.of({ 'aria-label': 'Java code editor' })

const extensions = [java(), neonTheme, label]

export default function CodeEditor({ value, onChange, readOnly = false }) {
  return (
    <div className="code-editor">
      <CodeMirror
        value={value}
        onChange={onChange}
        extensions={extensions}
        theme="none" // no built-in theme: ours (neonTheme) does all the styling
        height="auto"
        minHeight="320px"
        maxHeight="560px"
        readOnly={readOnly}
        autoFocus={false} // no auto-focus, so a phone keyboard does not pop up by itself
        basicSetup={{ lineNumbers: true, foldGutter: false, autocompletion: false, highlightActiveLine: true }}
      />
    </div>
  )
}