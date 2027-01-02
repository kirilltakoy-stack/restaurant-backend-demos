import { reactive, onUnmounted } from 'vue'
import { startRun, fetchHistory } from '@/api/events'
import type { RunHistory, Scenario, Outcome } from '@/models/events/Run'
import { hints, describeResult } from '@/helpers/events'
const pollInterval = 300
// После ответа 429 опрашиваем реже.
const slowPollInterval = 1000
const watchLimit = 30_000
// Если в конце наблюдения мешает ограничение частоты, пробуем ещё несколько раз.
const extraChecks = 3

export default function useRuns() {
  const state = reactive({
    scenario: 'failure_after_commit' as Scenario,
    history: null as RunHistory | null,
    eventId: '',
    summary: hints.failure_after_commit,
    busy: false,
    retry: false,
    attempted: false,
  })
  // При смене сценария ответы старого запуска больше не относятся к открытому журналу.
  let currentRun = 0
  let runId: string
  onUnmounted(() => currentRun++)
  function reset() {
    currentRun++
    runId = ''
    state.eventId = ''
    state.history = null
    state.retry = false
    state.busy = false
    state.attempted = false
    state.summary = hints[state.scenario]
  }
  async function watchRun(id: string, isCurrent: () => boolean): Promise<Outcome> {
    const deadline = Date.now() + watchLimit
    let last: RunHistory | null = null
    let limited = false
    let answered = false
    let interval = pollInterval
    let checksLeft = extraChecks
    while (isCurrent()) {
      const { history, pause } = await fetchHistory(id)
      if (!isCurrent()) break
      limited = pause > 0
      answered = history !== null
      if (history) {
        last = history
        state.history = history
      }
      if (['completed', 'dead_lettered', 'timed_out'].includes(history?.status ?? '')) break
      if (Date.now() >= deadline && !(limited && checksLeft-- > 0)) break
      if (limited) interval = slowPollInterval
      state.summary = limited
        ? 'Слишком много запросов. Проверяем реже…'
        : !history
          ? 'Нет связи с API. Продолжаем проверять…'
          : history.status === 'publish_failed'
            ? 'Брокер не подтвердил событие. Проверяем, дошло ли оно…'
            : 'Обрабатываем событие…'
      await new Promise((resolve) =>
        setTimeout(resolve, limited ? pause * 1000 + Math.random() * 500 : interval),
      )
    }
    return { history: last, limited, answered }
  }

  async function followRun() {
    if (!runId) return
    const run = currentRun
    state.retry = false
    state.busy = true
    const outcome = await watchRun(runId, () => run === currentRun)
    if (run !== currentRun) return
    state.summary = describeResult(outcome)
    state.retry = !outcome.answered || !['completed', 'dead_lettered'].includes(outcome.history?.status ?? '')
    state.busy = false
  }
  async function publish() {
    if (state.busy) return
    reset()
    const run = currentRun
    state.busy = true
    state.summary = 'Отправляем событие…'
    try {
      const { id, eventId } = await startRun(state.scenario)
      if (run !== currentRun) return
      state.eventId = eventId
      runId = id
      await followRun()
    } catch (error) {
      if (run === currentRun)
        state.summary = error instanceof Error ? error.message : 'API событий недоступен.'
    }
    if (run === currentRun) {
      state.busy = false
      state.attempted = true
    }
  }
  return { state, reset, publish, followRun }
}
