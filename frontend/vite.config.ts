import react from '@vitejs/plugin-react'
import { defineConfig, loadEnv } from 'vite'

export default defineConfig(({ mode }) => ({
  plugins: [react()],
  // Only for `npm run dev`: the API runs in the Docker container.
  // API_URL points to another one, so that development does not change the working database.
  server: { proxy: { '/api': loadEnv(mode, '.', 'API_URL').API_URL ?? 'http://localhost:8080' } },
}))
