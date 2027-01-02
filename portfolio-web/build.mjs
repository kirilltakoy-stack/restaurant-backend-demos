import { build } from 'vite'
import { copyFile, readFile, writeFile, mkdir } from 'node:fs/promises'

// Nginx обслуживает фиксированные пути с ревалидацией. Серверный бандл в публичный каталог не попадает.
await build({ build: { rollupOptions: { input: 'src/main.ts', output: { entryFileNames: 'js/main.js' } } } })
await build({ build: { ssr: 'src/prerender.ts', outDir: '.ssr' } })
const { render } = await import('./.ssr/prerender.js')
const page = await readFile('index.html', 'utf8')
const markup = await render()
await writeFile(
  'dist/index.html',
  page.replace('/src/main.ts', 'js/main.js').replace('<!--app-->', () => markup),
)
for (const folder of ['assets', 'css']) await mkdir('dist/' + folder, { recursive: true })
for (const file of [
  'robots.txt',
  'sitemap.xml',
  'menu.json',
  'assets/preview.png',
  'assets/touch-icon.png',
  'assets/stack.svg',
  'css/base.css',
  'css/portfolio.css',
  'css/demos.css',
]) {
  await copyFile(file, 'dist/' + file)
}
