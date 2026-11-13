import ReactMarkdown from 'react-markdown'
import remarkGfm from 'remark-gfm'

// Renders lesson Markdown. react-markdown turns the text into React elements and does NOT
// render raw HTML, so a lesson cannot inject scripts. Links open in a new tab.
const components = {
  a: ({ node, ...props }) => <a {...props} target="_blank" rel="noopener noreferrer" />,
  table: ({ node, ...props }) => (
    <div className="table-responsive">
      <table className="table table-sm table-bordered w-auto" {...props} />
    </div>
  ),
}

export default function MarkdownContent({ children }) {
  return (
    <div className="markdown-body">
      <ReactMarkdown remarkPlugins={[remarkGfm]} components={components}>
        {children}
      </ReactMarkdown>
    </div>
  )
}