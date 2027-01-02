import { it, expect, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import EventsView from '@/views/events/EventsView.vue'
import { json, limited } from './setup'
import { describeFlow, describeResult } from '@/helpers/events'
import type { RunHistory, RunStep } from '@/models/events/Run'
const started = () => json({ id: 'run-1', eventId: 'event-1' }, 202)
function step(name: string, publication = 1, event = 'order.paid'): RunStep {
  return {
    step: name,
    publication,
    event,
    at: '2030-01-01T10:00:00.000Z',
    delivery: 1,
    reason: null,
    redelivered: false,
  }
}
function history(overrides: Partial<RunHistory> = {}): RunHistory {
  return {
    scenario: 'normal',
    status: 'completed',
    steps: [],
    deliveries: 1,
    payments: 1,
    deadLetters: 0,
    loyalty: null,
    ...overrides,
  }
}
function open() {
  vi.useFakeTimers({ toFake: ['Date', 'setTimeout', 'clearTimeout'] })
  const api = vi.fn<typeof fetch>()
  vi.stubGlobal('fetch', api)
  const view = mount(EventsView)
  async function click(id = '#publish') {
    await view.get(id).trigger('click')
    await flushPromises()
  }
  return { view, api, click, summary: () => view.get('#summary').text() }
}
it('ждёт Retry-After и снижает частоту опроса', async () => {
  const { api, click, summary } = open()
  api
    .mockResolvedValueOnce(started())
    .mockResolvedValueOnce(limited())
    .mockResolvedValueOnce(json(history({ status: 'processing' })))
    .mockResolvedValueOnce(json(history()))
  await click()
  expect(summary()).toContain('реже')
  await vi.advanceTimersByTimeAsync(1999)
  expect(api).toHaveBeenCalledTimes(2)
  await vi.advanceTimersByTimeAsync(901)
  expect(api).toHaveBeenCalledTimes(3)
  await vi.advanceTimersByTimeAsync(700)
  expect(summary()).toBe('Доставок: 1, записей: 1.')
})
it.each(['limit', 'disconnect', 'processing'])(
  'после таймаута проверяет тот же запуск (%s)',
  async (mode) => {
    const { api, click, view, summary } = open()
    const pending = () => json(history({ status: 'processing' }))
    api
      .mockResolvedValueOnce(started())
      .mockResolvedValueOnce(pending())
      .mockImplementation(async () =>
        mode === 'limit' ? limited() : mode === 'processing' ? pending() : json({}, 503),
      )
    await click()
    await vi.advanceTimersByTimeAsync(45000)
    expect(summary()).toContain(mode === 'processing' ? 'не завершилась' : 'Итог получить не удалось')
    expect(view.get('#events-retry').attributes('hidden')).toBeUndefined()
    api.mockResolvedValueOnce(json(history()))
    await click('#events-retry')
    expect(api.mock.calls.slice(1).every(([url]) => url === '/v1/runs/run-1')).toBe(true)
    expect(summary()).toContain('записей: 1')
  },
)
it('не создаёт второй запуск после 429', async () => {
  const { api, click, summary } = open()
  api.mockResolvedValueOnce(limited())
  await click()
  expect(summary()).toContain('Запуск не создан')
  expect(api).toHaveBeenCalledTimes(1)
})
it('отбрасывает запоздалый ответ при смене сценария', async () => {
  const { view, api, click } = open()
  let resolve!: (r: Response) => void
  api.mockReturnValueOnce(new Promise<Response>((done) => (resolve = done)))
  await click()
  await view.get('input[value="normal"]').setValue()
  resolve(started())
  await flushPromises()
  expect(view.get('#event-id').text()).toBe('')
  expect(api).toHaveBeenCalledTimes(1)
})
it('показывает фактические данные Outbox и отделяет дубли от доставок', async () => {
  const { view, api, click, summary } = open()
  const out = 'payment.registered'
  await view.get('input[value="failure_after_publish"]').setValue()
  const run = history({
    scenario: 'failure_after_publish',
    loyalty: { events: 1, publications: 2, accruals: 1, points: 15 },
    steps: [step('mark_lost', 1, out), step('delivered', 2, out), step('duplicate', 2, out)],
  })
  api
    .mockResolvedValueOnce(json({ id: 'run-1', eventId: 'event-1', code: 'event_not_confirmed' }, 503))
    .mockResolvedValueOnce(json(run))
  await click()
  expect(view.findAll('#flow li')).toHaveLength(9)
  expect(view.get('#flow').text()).toContain('сбой до отметки')
  expect(view.get('#flow').text()).toContain('дубль пропущен')
  expect(view.findAll('#loyalty-metrics strong').map((x) => x.text())).toEqual(['1', '1', '2', '1', '15'])
  expect(summary()).toContain('Дубль пропущен')
  expect(view.findAll('#steps .message')).toHaveLength(2)
})
it('сопоставляет публикации по номеру и виду события', () => {
  for (const [event, index] of [
    ['order.paid', 1],
    ['payment.registered', 6],
  ] as const) {
    for (const number of [1, 2]) {
      const nodes = describeFlow(
        'failure_after_publish',
        history({ steps: [step('publish_failed', 1, event), step('delivered', number, event)] }),
      )
      expect(nodes[index].state === 'warn').toBe(number !== 1)
    }
  }
})
it('показывает DLQ без причины и различает повторную доставку и дубль', () => {
  const result = (run: RunHistory) => describeResult({ history: run, limited: false, answered: true })
  expect(result(history({ status: 'dead_lettered' }))).toContain('попало в DLQ.')
  expect(result(history({ deliveries: 2 }))).not.toContain('Дубль')
})
it('оставляет список открытым при выборе с клавиатуры', async () => {
  const { view, click } = open()
  await click('#scenario-toggle')
  const label = view.get('#scenarios label input')
  label.element.dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 0 }))
  await flushPromises()
  expect(view.get('#scenario-toggle').attributes('aria-expanded')).toBe('true')
  label.element.dispatchEvent(new MouseEvent('click', { bubbles: true, detail: 1 }))
  await flushPromises()
  expect(view.get('#scenario-toggle').attributes('aria-expanded')).toBe('false')
})

it('прокручивает к результату только для видимой группы показателей', async () => {
  const { view, api, click } = open()
  const trace = vi.spyOn(view.get('.trace').element, 'scrollIntoView')
  vi.spyOn(view.get('#loyalty-metrics').element, 'getBoundingClientRect').mockReturnValue(
    new DOMRect(0, innerHeight + 20, 300, 300),
  )
  api.mockResolvedValueOnce(limited()).mockResolvedValueOnce(limited())
  await click()
  expect(trace).not.toHaveBeenCalled()
  await view.get('input[value="failure_after_publish"]').setValue()
  await click()
  expect(trace).toHaveBeenCalledOnce()
})
