import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { VitePWA } from 'vite-plugin-pwa'

const apiProxy = {
  '/api': {
    target: 'http://127.0.0.1:8088',
    changeOrigin: true,
  },
}

// In development and local preview, the browser talks only to Vite.
// Vite forwards anything starting with /api to Apache, so the app stays same-origin.
export default defineConfig({
  plugins: [
    react(),
    VitePWA({
      // "prompt" keeps the new service worker waiting until the user clicks Update
      // (Part B shows the Update available banner).
      registerType: 'prompt',
      injectRegister: false,
      includeAssets: ['codelingologo.png', 'apple-touch-icon-180x180.png'],
      manifest: {
        id: '/',
        name: 'CodeLingo',
        short_name: 'CodeLingo',
        description:
          'Learn Java with short lessons, instant-feedback quizzes, sandboxed coding exercises and AI hints.',
        start_url: '/',
        scope: '/',
        display: 'standalone',
        orientation: 'portrait-primary',
        theme_color: '#202020',
        background_color: '#202020',
        icons: [
          {
            src: '/pwa-192x192.png',
            sizes: '192x192',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: '/pwa-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'any',
          },
          {
            src: '/pwa-maskable-512x512.png',
            sizes: '512x512',
            type: 'image/png',
            purpose: 'maskable',
          },
        ],
      },
      workbox: {
        // Precache the entire app shell, including bundled @fontsource fonts and icons.
        globPatterns: ['**/*.{js,css,html,ico,png,svg,woff,woff2}'],
        // SPA fallback for offline navigation, but NEVER intercept /api requests.
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/api\//],
        cleanupOutdatedCaches: true,
        runtimeCaching: [
          {
            // Cache GET requests for learning paths and opened lessons only,
            // so lessons already viewed can be read offline.
            // Grading, AI, progress, auth, admin, instructor and all POST/PUT/DELETE
            // requests are intentionally NOT matched and never cached.
            urlPattern: ({ url, request }) =>
              request.method === 'GET' &&
              url.origin === self.location.origin &&
              (/^\/api\/paths(\/\d+)?$/.test(url.pathname) ||
                /^\/api\/lessons\/\d+$/.test(url.pathname)),
            handler: 'StaleWhileRevalidate',
            options: {
              cacheName: 'codelingo-lessons-v1',
              expiration: {
                maxEntries: 60,
                maxAgeSeconds: 60 * 60 * 24 * 7, // 7 days
              },
              cacheableResponse: {
                statuses: [200],
              },
            },
          },
        ],
      },
    }),
  ],
  server: {
    port: 5173,
    proxy: apiProxy,
  },
  preview: {
    port: 4173,
    proxy: apiProxy,
  },
})