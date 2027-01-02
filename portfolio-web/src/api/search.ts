import type { MenuItem, SearchResult } from '@/models/search/Menu'
import { limitPause } from './limits'
const timeout = 6000
export async function fetchMenu(): Promise<MenuItem[]> {
  const response = await fetch('menu.json', { signal: AbortSignal.timeout(timeout) })
  if (!response.ok) throw new Error('Нет меню')
  return response.json()
}
export const endpoint = '/v1/search'

// Проверяем всю выдачу до отрисовки, чтобы счётчик и список блюд не расходились.
function isSearchResult(data: unknown): data is SearchResult {
  if (!data || typeof data !== 'object' || !('hits' in data) || !Array.isArray(data.hits)) return false
  return data.hits.every(
    (item) =>
      typeof item?.markedName === 'string' &&
      typeof item.markedItems === 'string' &&
      typeof item.group === 'string' &&
      typeof item.price === 'number',
  )
}

export async function fetchResults(params: URLSearchParams) {
  const response = await fetch(endpoint + '?' + params, { signal: AbortSignal.timeout(timeout) })
  const data: unknown = await response.json().catch((error) => {
    if (error instanceof SyntaxError) return null
    throw error
  })
  return {
    answer:
      'HTTP ' +
      response.status +
      '\n' +
      (data ? JSON.stringify(data, null, 2) : 'Тело ответа не в формате JSON.'),
    pause: limitPause(response),
    items: response.ok && isSearchResult(data) ? data.hits : null,
  }
}
