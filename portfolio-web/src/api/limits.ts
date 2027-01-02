// Сколько секунд сервер просит подождать. 0 — ограничения частоты нет.
export function limitPause(response: Response) {
  if (response.status !== 429) return 0
  const seconds = Number(response.headers.get('retry-after'))
  return seconds > 0 ? Math.min(Math.ceil(seconds), 30) : 1
}

export const limitMessage = (seconds: number) => 'Слишком много запросов. Повторите через ' + seconds + ' с.'
