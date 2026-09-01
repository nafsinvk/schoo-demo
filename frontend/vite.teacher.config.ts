import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

/**
 * The teacher app. A second build rather than a second section of the parent app: the
 * two have different audiences, different credentials and different token claims, and
 * nothing is gained by shipping a teacher the parent screens or the reverse.
 *
 * They share lib/ and components/ and both read the server's tokens.css, so the design
 * stays one system across all three portals.
 */
export default defineConfig({
  plugins: [react()],
  base: '/staff/',
  build: { outDir: '../staff', emptyOutDir: true, rollupOptions: { input: 'teacher.html' } },
  server: { proxy: { '/api': 'http://localhost:8100' } },
})
