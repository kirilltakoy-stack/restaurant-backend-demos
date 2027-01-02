import { readFile } from 'node:fs/promises'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import BookingView from '@/views/booking/BookingView.vue'
import SearchView from '@/views/search/SearchView.vue'
import EventsView from '@/views/events/EventsView.vue'
import { scenarios, type Scenario } from '@/models/events/Run'
import { reveal } from './setup'

// Запускается только командой web-test в сети тестового Compose. Запросы создают брони и оплаты.
describe.runIf(process.env.WEB_INTEGRATION === '1')('Сайт через общий Nginx', () => {
  beforeEach(() => {
    const request = globalThis.fetch
    vi.stubGlobal('fetch', (path: string, options: RequestInit) =>
      request(new URL(path, 'http://nginx/'), options),
    )
  })
  it('отдаёт собранный HTML, скрипт и те же сценарии, что в контракте', async () => {
    for (const file of ['index.html', 'js/main.js']) {
      const response = await fetch('/' + file)
      expect(response.status).toBe(200)
      expect((await response.text()) === (await readFile('dist/' + file, 'utf8'))).toBe(true)
    }
    const spec = await (await fetch('/events/doc?json')).json()
    expect(Object.keys(scenarios).sort()).toEqual(
      [...spec.components.schemas.StartRun.properties.scenario.enum].sort(),
    )
  })
  it.each(['race', 'repeat', 'loss'])(
    'бронирование %s и отмена',
    async (scenario) => {
      const view = mount(BookingView)
      await reveal(view.element)
      await vi.waitFor(() => expect(view.findAll('.tables button').length).toBeGreaterThan(0), {
        timeout: 10000,
      })
      if (scenario !== 'race') await view.get('input[value="' + scenario + '"]').setValue()
      async function submit(id = '#run') {
        await view.get(id).trigger('click')
        await vi.waitFor(() => expect(view.get('#run').attributes('disabled')).toBeUndefined(), {
          timeout: 18000,
        })
      }
      await submit()
      if (scenario === 'race')
        expect(
          view
            .findAll('.request code')
            .map((el) => el.text())
            .sort(),
        ).toEqual(['201 Created', '409 Conflict'])
      else {
        await submit()
        expect(view.get('#result').text()).toContain(scenario === 'loss' ? 'восстановлена' : 'UUID совпадают')
      }
      await submit('#cancel')
      expect(view.get('#result').text()).toContain('снова свободен')
    },
    40000,
  )
  it('ищет по фрагменту и применяет оба фильтра', async () => {
    const view = mount(SearchView)
    await reveal(view.element)
    const results = async (count: number) =>
      vi.waitFor(() => expect(view.findAll('#hits li')).toHaveLength(count), { timeout: 8000 })
    await results(2)
    await view.get('#query').setValue('дель')
    await results(2)
    expect(view.get('#hits strong mark').text().toLowerCase()).toContain('дель')
    await view.get('#query').setValue('лосось')
    await view.get('#category').setValue('Супы')
    await view.get('#price').setValue('400')
    await results(1)
    expect(view.get('#answer').text()).toContain('HTTP 200')
  }, 30000)
  const steps: Record<Scenario, string> = {
    normal: 'PUBLISH DELIVER COMMIT ACK',
    failure_after_commit: 'PUBLISH DELIVER COMMIT CLOSE REDELIVER DUPLICATE ACK',
    repeated_publication: 'PUBLISH DELIVER COMMIT ACK PUBLISH DELIVER DUPLICATE ACK',
    temporary_error: 'PUBLISH DELIVER RETRY REDELIVER COMMIT ACK',
    retries_exhausted: 'PUBLISH DELIVER RETRY REDELIVER RETRY REDELIVER REJECT DLQ',
    contract_violation: 'PUBLISH DELIVER REJECT DLQ',
    failure_after_publish:
      'PUBLISH DELIVER COMMIT ACK PUBLISH LOST DELIVER ACCRUE ACK PUBLISH DELIVER DUPLICATE ACK',
  }
  it.each(Object.keys(scenarios) as Scenario[])(
    'события %s',
    async (scenario) => {
      const view = mount(EventsView)
      await view.get('input[value="' + scenario + '"]').setValue()
      await view.get('#publish').trigger('click')
      await vi.waitFor(() => expect(view.get('#publish').attributes('disabled')).toBeUndefined(), {
        timeout: 40000,
        interval: 100,
      })
      expect(view.get('#event-id').text()).toMatch(/[0-9a-f-]{36}$/)
      const codes = view.findAll('#steps code').map((item) => item.text())
      const expected = steps[scenario].split(' ')
      // Публикация и работа потребителя идут параллельно, порядок записей между процессами не определён.
      expect([...codes].sort()).toEqual([...expected].sort())
      if (scenario === 'failure_after_publish') {
        expect(view.findAll('#loyalty-metrics strong').map((x) => x.text())).toEqual([
          '1',
          '1',
          '2',
          '1',
          '15',
        ])
      } else {
        const dlq = expected.includes('DLQ')
        const deliveries = expected.filter((x) => x.endsWith('DELIVER')).length
        expect(view.findAll('#delivery-metrics strong').map((x) => Number(x.text()))).toEqual([
          deliveries,
          dlq ? 0 : 1,
          dlq ? 1 : 0,
        ])
      }
    },
    45000,
  )
})
