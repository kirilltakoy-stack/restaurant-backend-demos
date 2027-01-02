// Таймаут может прийти как DOMException из другого контекста.
export function isTimeout(error: unknown) {
  return typeof error === 'object' && error !== null && 'name' in error && error.name === 'TimeoutError'
}
