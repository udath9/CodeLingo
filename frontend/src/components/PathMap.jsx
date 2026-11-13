import PathNode from './PathNode.jsx'

// The vertical, zig-zag path of lessons (the zig-zag is done in CSS).
export default function PathMap({ lessons }) {
  return (
    <ol className="path-map">
      {lessons.map((lesson) => (
        <PathNode key={lesson.id} lesson={lesson} />
      ))}
    </ol>
  )
}