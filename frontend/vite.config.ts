import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [react()],
  // Only for `npm run dev`: the API runs in the Docker container.
  server: { proxy: { '/api': 'http://localhost:8080' } },
})
