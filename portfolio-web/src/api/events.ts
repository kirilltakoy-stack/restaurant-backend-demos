import type { RunHistory, Scenario } from '@/models/events/Run'
import { limitMessage, limitPause } from './limits'
export async function startRun(scenario: Scenario): Promise<{ id: string; eventId: string }> {
  let response
  try {
    response = await fetch('/v1/runs', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ scenario }),
      signal: AbortSignal.timeout(8000),
    })
  } catch {
    throw new Error('Ответ API не получен. Событие могло быть отправлено, но номер запуска неизвестен.')
  }
  const pause = limitPause(response)
  if (pause) throw new Error('Запуск не создан. ' + limitMessage(pause))
  const data = await response.json().catch(() => null)
  // Без подтверждения брокера запуск всё равно создан, и событие могло дойти до обработчика.
  if (data?.id && (response.status === 202 || data.code === 'event_not_confirmed')) return data
  throw new Error(data?.error ?? 'API событий недоступен. Повторите позже.')
}

export async function fetchHistory(id: string): Promise<{ history: RunHistory | null; pause: number }> {
  try {
    const response = await fetch('/v1/runs/' + encodeURIComponent(id), { signal: AbortSignal.timeout(3000) })
    return { history: response.ok ? await response.json() : null, pause: limitPause(response) }
  } catch {
    return { history: null, pause: 0 }
  }
}
