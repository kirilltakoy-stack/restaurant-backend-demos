import { it, expect, vi } from 'vitest'
import { createSSRApp, nextTick } from 'vue'
import { render } from '@/prerender'
import App from '@/App.vue'
import './setup'
it('формирует HTML и гидратирует страницу без потери разметки', async () => {
  const root = document.createElement('div')
  root.innerHTML = await render()
  expect(root.querySelectorAll('.project')).toHaveLength(4)
  expect(root.querySelectorAll('input[name=case]')).toHaveLength(7)
  expect(root.querySelector('[style]')).toBeNull()
  const heading = root.querySelector('h1')
  const warn = vi.spyOn(console, 'warn')
  const error = vi.spyOn(console, 'error')
  const api = vi.fn()
  vi.stubGlobal('fetch', api)
  window.history.replaceState(null, '', '#events')
  const app = createSSRApp(App)
  app.mount(root)
  try {
    await nextTick()
    expect(root.querySelector('h1')).toBe(heading)
    expect(root.querySelector('.switcher [aria-current]')?.getAttribute('href')).toBe('#events')
    for (const id of ['search', 'demo']) {
      window.history.replaceState(null, '', '#' + id)
      window.dispatchEvent(new Event('hashchange'))
      await nextTick()
      expect(root.querySelector('section[id$="-panel"]:not([hidden])')?.id).toBe(id + '-panel')
    }
    expect(api).not.toHaveBeenCalled()
    expect(warn).not.toHaveBeenCalled()
    expect(error).not.toHaveBeenCalled()
  } finally {
    app.unmount()
  }
})
