import { afterEach, beforeEach, vi } from 'vitest'
import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
enableAutoUnmount(afterEach)
const observers = new Map<Element, IntersectionObserverCallback>()
beforeEach(() => {
  vi.stubGlobal(
    'IntersectionObserver',
    class {
      constructor(private callback: IntersectionObserverCallback) {}
      observe(target: Element) {
        observers.set(target, this.callback)
      }
      disconnect() {
        for (const [target, cb] of observers) if (cb === this.callback) observers.delete(target)
      }
    },
  )
  HTMLElement.prototype.scrollIntoView = vi.fn()
  vi.stubGlobal('matchMedia', () => ({ matches: false }))
})
afterEach(() => {
  vi.useRealTimers()
  observers.clear()
})
export async function reveal(element: Element) {
  const callback = observers.get(element)
  if (!callback) throw new Error('Панель не ожидает показа')
  callback(
    [{ target: element, isIntersecting: true } as IntersectionObserverEntry],
    {} as IntersectionObserver,
  )
  await flushPromises()
}
export const json = (data: unknown, status = 200) => Response.json(data, { status })
export const limited = () =>
  Response.json({ error: 'Лимит' }, { status: 429, headers: { 'retry-after': '2' } })
