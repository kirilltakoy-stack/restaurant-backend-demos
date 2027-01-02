import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'
export default defineConfig({
  plugins: [vue({ template: { transformAssetUrls: false } })],
  resolve: { alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) } },
  test: { environment: 'jsdom', restoreMocks: true, unstubGlobals: true },
  server: {
    proxy: {
      '^/(v1/|(?:search/|events/)?doc|swagger/)': process.env.PORTFOLIO_API ?? 'http://127.0.0.1:8765',
    },
  },
})
