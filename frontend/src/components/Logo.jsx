// The CodeLingo knight. The file lives in frontend/public/codelingologo.png.
export default function Logo({ size = 48, decorative = false, className = '' }) {
  return (
    <img
      src="/codelingologo.png"
      width={size}
      height={size}
      alt={decorative ? '' : 'CodeLingo mascot: a coding knight with a curly-brace shield and a semicolon sword'}
      className={`logo-img ${className}`.trim()}
    />
  )
}