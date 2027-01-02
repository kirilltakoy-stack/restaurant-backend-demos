import { isTimeout } from '@/api/timeout'
import type { BookingRequest, Reservation, Slot } from '@/models/booking/Reservation'
import { limitMessage, limitPause } from './limits'
export class BookingError extends Error {
  constructor(
    message: string,
    readonly status?: number,
    readonly limited = false,
    readonly rejected = false,
  ) {
    super(message)
  }
}
interface Options {
  key?: string
  discard?: boolean
  exchange?: (value: string) => void
}
interface Reply<T> {
  code: number
  data: T
  discarded?: false
}
const endpoint = '/v1/reservations'
// При этих ошибках бронь точно не создана, и повтор тех же данных даст тот же ответ.
const rejections = ['validation_failed', 'booking_not_allowed', 'table_not_found']
// Показываем код из ответа сервера, а не ожидаемый. HTTP/2 не передаёт текст статуса, поэтому подписи свои.
export function httpStatus(code: number) {
  const names: Record<number, string> = { 200: 'OK', 201: 'Created', 409: 'Conflict' }
  return names[code] ? code + ' ' + names[code] : 'HTTP ' + code
}

async function request<T>(
  runId: string,
  path: string,
  method?: string,
  body?: BookingRequest,
  options?: Options & { discard?: false },
): Promise<Reply<T>>
async function request<T>(
  runId: string,
  path: string,
  method: string,
  body: BookingRequest,
  options: Options,
): Promise<Reply<T> | { discarded: true }>
async function request<T>(
  runId: string,
  path: string,
  method = 'GET',
  body?: BookingRequest,
  { key, discard = false, exchange }: Options = {},
): Promise<Reply<T> | { discarded: true }> {
  const headers: Record<string, string> = { 'Content-Type': 'application/json', 'X-Demo-Run': runId }
  if (key) headers['Idempotency-Key'] = key
  const sent =
    [method + ' ' + path, ...Object.entries(headers).map(([name, value]) => name + ': ' + value)].join('\n') +
    '\n\n' +
    JSON.stringify(body, null, 2)
  const show = (answer: string) => {
    exchange?.(sent + '\n\n— Ответ —\n' + answer)
  }
  show('Ждём…')
  let answered = false
  try {
    const response = await fetch(path, {
      method,
      headers,
      body: JSON.stringify(body),
      signal: AbortSignal.timeout(8000),
    })
    // Имитируем потерю только после успешной записи. UUID из первого ответа не читаем.
    if (discard && response.ok) {
      await response.body?.cancel()
      answered = true
      show(httpStatus(response.status) + '\nСайт отбросил тело ответа, не читая его.')
      return { discarded: true }
    }
    const json = /^application\/json\b/i.test(response.headers.get('content-type') ?? '')
    const data = json ? await response.json() : null
    answered = true
    show(
      httpStatus(response.status) +
        '\n' +
        (data ? JSON.stringify(data, null, 2) : 'Тело ответа не в формате JSON.'),
    )
    const conflict = path === endpoint && response.status === 409
    if (!response.ok && !conflict) {
      // Запрос сверх предела до приложения не дошёл и сам ничего не изменил.
      const pause = limitPause(response)
      throw new BookingError(
        pause ? limitMessage(pause) : data?.error || 'Ошибка API.',
        response.status,
        pause > 0,
        pause > 0 || rejections.includes(data?.code),
      )
    }
    if (!data) throw new Error('Не удалось прочитать ответ API.')
    return { code: response.status, data }
  } catch (error) {
    if (!answered) show('Ответ не получен или не прочитан.')
    if (isTimeout(error)) throw new Error('Время ожидания ответа истекло.')
    if (error instanceof SyntaxError) throw new Error('Не удалось прочитать ответ API.')
    if (error instanceof TypeError) throw new Error('Нет связи с API.')
    throw error
  }
}

export async function available(runId: string, slot: Slot) {
  const params = new URLSearchParams({ ...slot, restaurantId: String(slot.restaurantId) })
  const { data } = await request<{ tableIds: number[] }>(runId, '/v1/tables/availability?' + params)
  return data.tableIds
}
export function reserve(runId: string, body: BookingRequest, options: Options) {
  return request<Reservation>(runId, endpoint, 'POST', body, options)
}
export function cancelReservation(runId: string, id: string) {
  return request<Reservation>(runId, endpoint + '/' + id + '/cancel', 'POST')
}
