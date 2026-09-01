import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'
import { renameSync } from 'node:fs'

/**
 * The teacher app. A second build rather than a second section of the parent app: the
 * two have different audiences, different credentials and different token claims, and
 * nothing is gained by shipping a teacher the parent screens or the reverse.
 *
 * They share lib/ and components/ and both read the server's tokens.css, so the design
 * stays one system across all three portals.
 */
/**
 * Rollup needs a named entry, but the server has to serve the app at /staff/, so the
 * output has to be index.html. Doing it here rather than in an npm script means every
 * way of running this build produces a servable directory — a plain `vite build -c`
 * used to leave teacher.html behind and a 404 at /staff/.
 */
const serveAsIndex = {
  name: 'teacher-html-to-index',
  closeBundle() { renameSync('../staff/teacher.html', '../staff/index.html') },
}

export default defineConfig({
  plugins: [react(), serveAsIndex],
  base: '/staff/',
  build: { outDir: '../staff', emptyOutDir: true, rollupOptions: { input: 'teacher.html' } },
  server: { proxy: { '/api': 'http://localhost:8100' } },
})
