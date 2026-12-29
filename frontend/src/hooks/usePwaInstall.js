import { useCallback, useEffect, useState } from 'react'

function detectStandalone() {
  if (typeof window === 'undefined') return false
  return (
    window.matchMedia?.('(display-mode: standalone)').matches ||
    window.navigator.standalone === true
  )
}

function detectIosSafari() {
  if (typeof navigator === 'undefined') return false
  const ua = navigator.userAgent || ''
  const isIos =
    /iPad|iPhone|iPod/.test(ua) ||
    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)
  const isWebkit = /WebKit/i.test(ua)
  const isOtherBrowser = /CriOS|FxiOS|EdgiOS|OPiOS/i.test(ua)
  return isIos && isWebkit && !isOtherBrowser
}

/**
 * Captures the browser's beforeinstallprompt event so we can render our own Install button,
 * and detects iOS Safari (which requires Share -> Add to Home Screen).
 */
export function usePwaInstall() {
  const [deferredPrompt, setDeferredPrompt] = useState(null)
  const [isInstalled, setIsInstalled] = useState(detectStandalone)
  const [iosDismissed, setIosDismissed] = useState(() => {
    try {
      return sessionStorage.getItem('codelingo:ios_hint_dismissed') === '1'
    } catch {
      return false
    }
  })

  useEffect(() => {
    const handleBeforeInstall = (event) => {
      event.preventDefault()
      setDeferredPrompt(event)
    }

    const handleInstalled = () => {
      setIsInstalled(true)
      setDeferredPrompt(null)
    }

    window.addEventListener('beforeinstallprompt', handleBeforeInstall)
    window.addEventListener('appinstalled', handleInstalled)

    return () => {
      window.removeEventListener('beforeinstallprompt', handleBeforeInstall)
      window.removeEventListener('appinstalled', handleInstalled)
    }
  }, [])

  const promptInstall = useCallback(async () => {
    if (!deferredPrompt) return false
    deferredPrompt.prompt()
    const choice = await deferredPrompt.userChoice
    setDeferredPrompt(null)
    if (choice?.outcome === 'accepted') {
      setIsInstalled(true)
      return true
    }
    return false
  }, [deferredPrompt])

  const dismissIosHint = useCallback(() => {
    setIosDismissed(true)
    try {
      sessionStorage.setItem('codelingo:ios_hint_dismissed', '1')
    } catch {
      /* ignore */
    }
  }, [])

  const canInstall = !isInstalled && deferredPrompt !== null
  const showIosHint = !isInstalled && !canInstall && !iosDismissed && detectIosSafari()

  return { canInstall, isInstalled, promptInstall, showIosHint, dismissIosHint }
}