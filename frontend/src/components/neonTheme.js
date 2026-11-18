import { HighlightStyle, syntaxHighlighting } from '@codemirror/language'
import { EditorView } from '@codemirror/view'
import { tags as t } from '@lezer/highlight'

// CodeLingo palette (see styles/theme.css)
const LIME = '#b9ff00'
const PALE_LIME = '#e1ff8a'
const WHITE = '#ffffff'
const OFFWHITE = '#f4f4f0'
const GREY = '#d1d1d1'
const MUTED = '#a5a5a5'
const BLACK = '#111111'
const CHARCOAL = '#202020'
const DANGER = '#ff4a2b'

// Part 1: the editor itself (background, caret, selection, gutters, brackets).
const chrome = EditorView.theme(
  {
    '&': { color: OFFWHITE, backgroundColor: BLACK },
    '.cm-content': { caretColor: LIME },
    '.cm-cursor, .cm-dropCursor': { borderLeftColor: LIME, borderLeftWidth: '2px' },
    // a clear focus indicator for keyboard users
    '&.cm-focused': { outline: `3px solid ${LIME}`, outlineOffset: '-3px' },
    '.cm-selectionBackground': { backgroundColor: 'rgba(185, 255, 0, 0.18)' },
    '&.cm-focused > .cm-scroller > .cm-selectionLayer .cm-selectionBackground': {
      backgroundColor: 'rgba(185, 255, 0, 0.3)',
    },
    '.cm-activeLine': { backgroundColor: 'rgba(185, 255, 0, 0.06)' },
    '.cm-gutters': {
      backgroundColor: CHARCOAL,
      color: MUTED,
      border: 'none',
      borderRight: `2px solid ${BLACK}`,
    },
    '.cm-activeLineGutter': { backgroundColor: 'rgba(185, 255, 0, 0.14)', color: LIME },
    '.cm-matchingBracket, &.cm-focused .cm-matchingBracket': {
      backgroundColor: 'rgba(185, 255, 0, 0.25)',
      outline: `1px solid ${LIME}`,
      color: WHITE,
    },
    '.cm-nonmatchingBracket, &.cm-focused .cm-nonmatchingBracket': {
      backgroundColor: 'rgba(255, 74, 43, 0.3)',
      color: WHITE,
    },
  },
  { dark: true }
)

// Part 2: the colour of each kind of code.
const syntax = HighlightStyle.define([
  {
    tag: [t.keyword, t.controlKeyword, t.operatorKeyword, t.definitionKeyword, t.moduleKeyword, t.modifier, t.self],
    color: LIME,
    fontWeight: '700',
  },
  { tag: [t.typeName, t.className, t.namespace], color: WHITE, fontWeight: '700' },
  { tag: [t.string, t.special(t.string), t.character], color: PALE_LIME },
  { tag: [t.number, t.bool, t.null, t.atom], color: GREY },
  { tag: [t.function(t.variableName), t.function(t.propertyName), t.definition(t.variableName)], color: WHITE },
  { tag: [t.annotation], color: PALE_LIME },
  { tag: [t.operator, t.punctuation, t.bracket, t.separator], color: GREY },
  { tag: [t.comment, t.lineComment, t.blockComment, t.docComment], color: MUTED, fontStyle: 'italic' },
  { tag: t.invalid, color: DANGER, textDecoration: 'underline' },
])

export const neonTheme = [chrome, syntaxHighlighting(syntax)]