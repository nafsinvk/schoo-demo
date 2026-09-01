import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  // The app is served from /portal/ on the same origin as the API, so it needs no CORS and
  // no second host. Built output is committed, because Hostinger shared hosting has no
  // Node and cannot build on deploy.
  base: '/portal/',
  build: {
    outDir: '../portal',
    emptyOutDir: true,
  },
  server: {
    // In dev the SPA runs on :5173 and proxies the API to the PHP server, so the same
    // relative paths work in both places and no build-time base URL is needed.
    proxy: { '/api': 'http://localhost:8100' },
  },
})
