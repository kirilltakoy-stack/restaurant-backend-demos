import { it, expect, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import BookingView from '@/views/booking/BookingView.vue'
import { limitPause } from '@/api/limits'
import { json, limited, reveal } from './setup'
const reservation = {
  id: 'a',
  status: 'confirmed',
  channel: 'web',
  tableId: 1,
  start: '2026-01-01T10:00:00Z',
  end: '2026-01-01T11:00:00Z',
}
async function open(scenario = 'race') {
  const api = vi.fn<typeof fetch>().mockResolvedValueOnce(json({ tableIds: [1, 2, 3] }))
  vi.stubGlobal('fetch', api)
  const view = mount(BookingView)
  expect(api).not.toHaveBeenCalled()
  await reveal(view.element)
  if (scenario !== 'race') await view.get('input[value="' + scenario + '"]').setValue()
  async function click(id = '#run') {
    await view.get(id).trigger('click')
    await flushPromises()
  }
  return { view, api, click, result: () => view.get('#result').text() }
}
it('теряет только тело первого ответа и сохраняет ключ при 429 на повторе', async () => {
  const { api, click, view, result } = await open('loss')
  const first = json(reservation, 201)
  const read = vi.spyOn(first, 'json')
  api
    .mockResolvedValueOnce(first)
    .mockResolvedValueOnce(limited())
    .mockResolvedValueOnce(json(reservation, 201))
  await click()
  expect(read).not.toHaveBeenCalled()
  expect(view.get('#first-exchange').text()).toContain('не читая')
  await click()
  expect(result()).toContain('тем же ключом')
  expect(view.get('#booking-fields').attributes()).toHaveProperty('disabled')
  await click()
  expect(result()).toContain('восстановлена')
  const request = api.mock.calls[1][1]!
  expect(new Headers(request.headers).get('Idempotency-Key')).toBeTruthy()
  for (const [, options] of api.mock.calls.slice(2)) {
    expect(options?.headers).toEqual(request.headers)
    expect(options?.body).toEqual(request.body)
  }
})
it('показывает фактический HTTP-код, сверяет UUID и учитывает отмену', async () => {
  const { api, click, result, view } = await open('repeat')
  for (const reply of [
    json(reservation),
    json(reservation, 201),
    json({ ...reservation, id: 'b' }, 201),
    limited(),
    json({}),
    json({ tableIds: [1] }),
    json({ ...reservation, status: 'cancelled' }, 201),
  ])
    api.mockResolvedValueOnce(reply)
  await click()
  expect(view.get('.request code').text()).toBe('200 OK')
  await click()
  expect(result()).toContain('UUID совпадают')
  await click()
  expect(result()).toContain('другой UUID')
  await click('#cancel')
  expect(result()).toContain('отмену не принят')
  await click('#cancel')
  expect(result()).toContain('снова свободен')
  await click()
  expect(result()).toContain('не занял стол')
})
it.each([429, 409, 503])('учитывает второй ответ в гонке, HTTP %s', async (status) => {
  const { api, click, result, view } = await open()
  api.mockResolvedValueOnce(json(reservation, 201)).mockResolvedValueOnce(json({}, status))
  await click()
  expect(view.get('#cancel').attributes('hidden')).toBeUndefined()
  expect(result()).toContain(
    status === 429 ? 'конкуренции не было' : status === 409 ? 'пересечения' : 'не подтверждён',
  )
})
it('сообщает о нарушении защиты при двух ответах 201 и не выбирает бронь для отмены', async () => {
  const { api, click, view, result } = await open()
  api
    .mockResolvedValueOnce(json(reservation, 201))
    .mockResolvedValueOnce(json({ ...reservation, channel: 'app', id: 'b' }, 201))
  await click()
  expect(view.findAll('.request code').map((code) => code.text())).toEqual(['201 Created', '201 Created'])
  expect(result()).toContain('Нарушена защита от двойной брони')
  expect(result()).not.toContain('отклонена')
  expect(view.get('#cancel').attributes('hidden')).toBeDefined()
})

it('не считает неожиданный 200 и конфликт подтверждением защиты', async () => {
  const { api, click, result } = await open()
  api.mockResolvedValueOnce(json(reservation, 200)).mockResolvedValueOnce(json({}, 409))
  await click()
  expect(result()).toContain('неожиданный код')
  expect(result()).not.toContain('отклонена')
})

it('учитывает победу приложения при конфликте у сайта', async () => {
  const { api, click, result } = await open()
  api.mockResolvedValueOnce(json({}, 409)).mockResolvedValueOnce(json({ ...reservation, channel: 'app' }, 201))
  await click()
  expect(result()).toContain('через приложение')
  expect(result()).toContain('пересечения')
})

it('оставляет неопределённый результат, когда один запрос не дошёл', async () => {
  const { api, click, result } = await open()
  api.mockResolvedValueOnce(limited()).mockRejectedValueOnce(new TypeError())
  await click()
  expect(result()).toContain('не подтверждено')
})
it('снимает блокировку после отказа, сохраняет ключ при неизвестном результате', async () => {
  const { api, click, view, result } = await open('repeat')
  api
    .mockResolvedValueOnce(limited())
    .mockRejectedValueOnce(new TypeError())
    .mockResolvedValueOnce(json({ code: 'validation_failed' }, 422))
  await click()
  expect(result()).toContain('Бронь не создана')
  expect(view.get('#booking-fields').attributes('disabled')).toBeUndefined()
  await click()
  expect(view.get('#booking-key code').text()).not.toBe('')
  await click()
  expect(view.get('#booking-key code').text()).toBe('')
})
it('не имитирует потерю ответа при конфликте', async () => {
  const { api, click, result } = await open('loss')
  api.mockResolvedValueOnce(json({}, 409))
  await click()
  expect(result()).toContain('Стол уже занят')
})
it('ограничивает паузу с учётом Retry-After', () => {
  for (const [header, seconds] of [
    ['-1', 1],
    ['wrong', 1],
    ['2.3', 3],
    ['60', 30],
  ] as const)
    expect(limitPause(new Response(null, { status: 429, headers: { 'Retry-After': header } }))).toBe(seconds)
})

it('после отказа загрузки повторно получает столы и отправляет выбранный интервал UTC', async () => {
  const api = vi
    .fn<typeof fetch>()
    .mockResolvedValueOnce(limited())
    .mockResolvedValueOnce(json({ tableIds: [1, 3] }))
    .mockResolvedValueOnce(json(reservation, 201))
  vi.stubGlobal('fetch', api)
  const view = mount(BookingView)
  await reveal(view.element)
  expect(view.get('#mode').text()).toContain('Ограничение')
  await view.get('#booking-retry').trigger('click')
  await flushPromises()
  await view.get('input[value="repeat"]').setValue()
  await view.get('.tables button[value="3"]').trigger('click')
  await view.get('#start').setValue('2031-02-02T18:00')
  await view.get('#end').setValue('2031-02-02T17:00')
  await view.get('#run').trigger('click')
  expect(api).toHaveBeenCalledTimes(2)
  expect(view.get('#result').text()).toContain('Проверьте время')
  await view.get('#end').setValue('2031-02-02T19:00')
  await view.get('#run').trigger('click')
  await flushPromises()
  expect(JSON.parse(String(api.mock.calls[2][1]?.body))).toMatchObject({
    tableId: 3,
    start: '2031-02-02T18:00:00Z',
    end: '2031-02-02T19:00:00Z',
  })
})
it('на узком экране прокручивает к кнопке и учитывает reduced motion', async () => {
  const { api, click, view } = await open('repeat')
  vi.stubGlobal('matchMedia', () => ({ matches: true }))
  const submit = view.get('#run').element
  const scroll = vi.spyOn(submit, 'scrollIntoView')
  vi.spyOn(view.get('.trace').element, 'getBoundingClientRect').mockReturnValue(
    new DOMRect(0, innerHeight + 20, 300, 300),
  )
  api.mockResolvedValueOnce(json(reservation, 201))
  await click()
  expect(scroll).toHaveBeenCalledWith({ block: 'start', behavior: 'auto' })
})
