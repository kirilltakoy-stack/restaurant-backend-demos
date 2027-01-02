import { isTimeout } from '@/api/timeout'
import { computed, ref, onUnmounted } from 'vue'
import { endpoint, fetchMenu, fetchResults } from '@/api/search'
import { limitMessage } from '@/api/limits'
import type { Hit, MenuItem } from '@/models/search/Menu'

export default function useSearch() {
  const query = ref('филаделфия'),
    category = ref(''),
    price = ref(0)
  const menu = ref<MenuItem[]>([]),
    hits = ref<Hit[]>([])
  const prices = computed(() => menu.value.map((item) => item.price))
  const min = computed(() => Math.min(...prices.value)),
    max = computed(() => Math.max(...prices.value))
  const groups = computed(() => [...new Set(menu.value.map((item) => item.group))])
  const found = ref(''),
    near = ref(''),
    answer = ref(''),
    payload = ref('')
  const retry = ref(false)
  let version = 0
  let timer: ReturnType<typeof setTimeout>
  onUnmounted(() => {
    version++
    clearTimeout(timer)
  })
  function showFound(text: string, short: string) {
    found.value = text
    near.value = short
  }
  function showOutage() {
    showFound('Поиск сейчас недоступен.', 'Недоступен')
    retry.value = true
  }
  function search() {
    if (!menu.value.length) return
    // После смены фильтра даже уже отправленный запрос не должен перезаписать новые результаты.
    const current = ++version
    clearTimeout(timer)
    const params = new URLSearchParams({ query: query.value.trim(), price: String(price.value) })
    if (category.value) params.set('category', category.value)
    payload.value = [
      'GET ' + endpoint,
      ...[...params].map(([key, value]) => '  ' + key + ' = ' + value),
    ].join('\n')
    answer.value = 'Ждём ответ…'
    hits.value = []
    retry.value = false
    showFound('Идёт поиск…', 'Ищем…')
    async function send(retried = false) {
      try {
        const result = await fetchResults(params)
        if (current !== version) return
        answer.value = result.answer
        const { items, pause } = result
        if (pause && !retried) {
          showFound('Слишком много запросов. Повторим через ' + pause + ' с…', 'Ждём…')
          timer = setTimeout(() => send(true), pause * 1000 + Math.random() * 500)
          return
        }
        if (pause) {
          showFound(limitMessage(pause), 'Подождите')
          retry.value = true
          return
        }

        if (!items) return showOutage()
        hits.value = items
        if (items.length)
          showFound('Найдено ' + items.length + ' из ' + menu.value.length, 'Найдено: ' + items.length)
        else showFound('Ничего не найдено. Измените запрос или сбросьте фильтры.', 'Не найдено')
      } catch (error) {
        if (current !== version) return
        answer.value = isTimeout(error) ? 'Время ожидания ответа истекло.' : 'Ответ не получен.'
        showOutage()
      }
    }

    timer = setTimeout(() => send(), 180)
  }
  async function openMenu() {
    retry.value = false
    found.value = 'Загружаем меню…'
    try {
      const data = await fetchMenu()
      if (!data.length) throw new Error('Пустое меню')
      menu.value = data
      price.value = max.value
      search()
    } catch {
      found.value = 'Не удалось открыть меню.'
      retry.value = true
    }
  }
  return {
    menu,
    hits,
    query,
    category,
    price,
    min,
    max,
    groups,
    found,
    near,
    answer,
    payload,
    retry,
    openMenu,
    search,
  }
}
