import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

export default defineConfig({
  plugins: [vue(), tailwindcss()],
  // En développement, l'API est celle du conteneur Docker.
  server: { proxy: { '/api': 'http://localhost:4321' } },
})
