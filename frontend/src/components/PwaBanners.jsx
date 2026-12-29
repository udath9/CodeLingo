import { useRegisterSW } from 'virtual:pwa-register/react'
import { useOnlineStatus } from '../hooks/useOnlineStatus.js'

/**
 * Registers the Workbox service worker and renders:
 * - An offline notice when the browser loses connectivity.
 * - An "Update available" banner when a newly deployed build is waiting.
 */
export default function PwaBanners() {
  const isOnline = useOnlineStatus()
  const {
    needRefresh: [needRefresh, setNeedRefresh],
    updateServiceWorker,
  } = useRegisterSW({
    onRegisterError(error) {
      console.error('Service worker registration failed:', error)
    },
  })

  if (isOnline && !needRefresh) return null

  return (
    <div className="pwa-banners">
      {!isOnline && (
        <div className="pwa-banner pwa-banner--offline" role="status" aria-live="polite">
          <span className="tag tag--dark">OFFLINE</span>
          <span className="pwa-banner__text">
            You&apos;re offline. Lessons you&apos;ve already opened are available to read; quizzes,
            code runs and AI hints need a connection.
          </span>
        </div>
      )}

      {needRefresh && (
        <div className="pwa-banner pwa-banner--update" role="status" aria-live="polite">
          <span className="tag tag--lime">UPDATE</span>
          <span className="pwa-banner__text">A newer version of CodeLingo is ready.</span>
          <div className="d-flex gap-2 ms-auto">
            <button
              type="button"
              className="btn btn-primary btn-sm"
              onClick={() => updateServiceWorker(true)}
            >
              Update now
            </button>
            <button
              type="button"
              className="btn btn-outline-primary btn-sm"
              onClick={() => setNeedRefresh(false)}
            >
              Later
            </button>
          </div>
        </div>
      )}
    </div>
  )
}