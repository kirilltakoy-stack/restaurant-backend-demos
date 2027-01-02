import { it, expect, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import SearchView from '@/views/search/SearchView.vue'
import { json, limited, reveal } from './setup'
const menu = [
  { group: 'Супы', price: 300 },
  { group: 'Роллы', price: 500 },
]
const result = (name: string) =>
  json({ hits: [{ ...menu[0], markedName: name, markedItems: '<mark>Лосось</mark>' }] })
async function open(first = json(menu)) {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  const api = vi.fn<typeof fetch>().mockResolvedValueOnce(first)
  vi.stubGlobal('fetch', api)
  const view = mount(SearchView)
  expect(api).not.toHaveBeenCalled()
  await reveal(view.element)
  return { view, api }
}
it('не подменяет новый ответ старым и экранирует HTML', async () => {
  const { api, view } = await open()
  let resolve!: (response: Response) => void
  api
    .mockReturnValueOnce(new Promise<Response>((done) => (resolve = done)))
    .mockResolvedValueOnce(result('<img src=x><mark>дель</mark>'))
  await vi.advanceTimersByTimeAsync(180)
  await view.get('#query').setValue('дель')
  await view.get('#category').setValue('Супы')
  await view.get('#price').setValue('400')
  await vi.advanceTimersByTimeAsync(180)
  resolve(result('Старый'))
  await flushPromises()
  expect(view.get('#hits strong mark').text()).toBe('дель')
  expect(view.find('#hits img').exists()).toBe(false)
  expect(view.get('#payload').text()).toContain('query = дель\n  price = 400\n  category = Супы')
  expect(view.get('#found-near').text()).toBe('Найдено: 1')
})
it('отклоняет неполную выдачу целиком и позволяет повторить поиск', async () => {
  const { api, view } = await open()
  const valid = { ...menu[0], markedName: 'Суп', markedItems: 'Лосось' }
  const incomplete = { ...menu[1], markedName: 'Ролл' }
  api
    .mockResolvedValueOnce(json({ hits: [valid, incomplete] }))
    .mockResolvedValueOnce(result('Ролл'))

  await vi.advanceTimersByTimeAsync(180)
  expect(view.findAll('#hits li')).toHaveLength(0)
  expect(view.get('#found').text()).toContain('недоступен')
  expect(view.get('#answer').text()).toContain('HTTP 200')
  expect(view.get('#search-retry').attributes('hidden')).toBeUndefined()

  await view.get('#search-retry').trigger('click')
  await vi.advanceTimersByTimeAsync(180)
  expect(view.get('#hits strong').text()).toBe('Ролл')
  expect(view.get('#search-retry').attributes('hidden')).toBeDefined()
})

it('повторяет загрузку меню и делает один автоматический повтор поиска', async () => {
  const { api, view } = await open(json({}, 503))
  expect(view.get('#found').text()).toContain('открыть меню')
  api
    .mockResolvedValueOnce(json(menu))
    .mockResolvedValueOnce(limited())
    .mockResolvedValueOnce(limited())
    .mockResolvedValueOnce(result('Новый'))
  await view.get('#search-retry').trigger('click')
  await vi.advanceTimersByTimeAsync(2000)
  expect(api).toHaveBeenCalledTimes(3)
  await vi.advanceTimersByTimeAsync(5000)
  expect(api).toHaveBeenCalledTimes(4)
  expect(view.get('#search-retry').attributes('hidden')).toBeUndefined()
  await view.get('#search-retry').trigger('click')
  await vi.advanceTimersByTimeAsync(180)
  expect(view.get('#hits strong').text()).toBe('Новый')
})
it('различает ошибку HTTP, HTML, таймаут и потерю связи', async () => {
  const { api, view } = await open()
  api
    .mockResolvedValueOnce(json({ code: 'error' }, 503))
    .mockResolvedValueOnce(new Response('<html>'))
    .mockRejectedValueOnce(new DOMException('timeout', 'TimeoutError'))
    .mockRejectedValueOnce(new TypeError())
  for (const text of ['HTTP 503', 'не в формате JSON', 'истекло', 'не получен']) {
    await vi.advanceTimersByTimeAsync(180)
    expect(view.get('#answer').text()).toContain(text)
    expect(view.get('#found').text()).toContain('недоступен')
    await view.get('#search-retry').trigger('click')
  }
})

it('отменяет отложенный повтор при смене запроса', async () => {
  const { api, view } = await open()
  api
    .mockResolvedValueOnce(limited())
    .mockResolvedValueOnce(result('Новый'))
    .mockResolvedValueOnce(json({ hits: [] }))
  await vi.advanceTimersByTimeAsync(180)
  await view.findAll('.samples button')[1].trigger('click')
  await vi.advanceTimersByTimeAsync(3000)
  expect(api).toHaveBeenCalledTimes(3)
  expect(view.get('#payload').text()).toContain('query = дель')
  await view.get('#clear').trigger('click')
  await vi.advanceTimersByTimeAsync(180)
  expect(view.get('#found-near').text()).toBe('Не найдено')
})
