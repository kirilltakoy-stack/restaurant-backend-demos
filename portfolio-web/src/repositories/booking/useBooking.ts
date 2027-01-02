import { reactive, ref } from 'vue'
import { available, cancelReservation, reserve, httpStatus, BookingError } from '@/api/booking'
import type { Delivery, Reservation, Scenario, Slot } from '@/models/booking/Reservation'
const restaurantId = 1 // Демонстрационный зал из миграции.

const channels = ['web', 'app'] as const
const blank = () => ({ message: 'Ожидание', style: '', id: '', exchange: 'Запрос ещё не отправлен.' })
function asError(error: unknown) {
  return error instanceof BookingError
    ? error
    : new BookingError(error instanceof Error ? error.message : 'Ошибка API.')
}
export default function useBooking() {
  const state = reactive({
    scenario: 'race' as Scenario,
    tableId: 0,
    tables: [] as number[],
    start: '',
    end: '',
    result: '',
    mode: '',
    action: 'Отправить два запроса',
    busy: false,
    retry: false,
    delivery: null as Delivery | null,
    reservation: null as Reservation | null,
  })
  const replies = ref([blank(), blank()])
  let runId: string
  function status(index: number, message: string, style = '') {
    Object.assign(replies.value[index], { message, style })
  }
  function exchange(index: number) {
    return (value: string) => (replies.value[index].exchange = value)
  }
  function interval() {
    // Введённые часы в демонстрации трактуются как UTC независимо от часового пояса посетителя.
    const utc = (date: string) => new Date(date + 'Z')
    if (!state.start || !state.end || !(utc(state.start) < utc(state.end)))
      throw new Error('Проверьте время начала и окончания.')
    const format = (date: string) => utc(date).toISOString().replace('.000Z', 'Z')
    return { restaurantId, start: format(state.start), end: format(state.end) }
  }
  function resetDelivery() {
    state.delivery = null
    state.action = state.scenario === 'race' ? 'Отправить два запроса' : 'Отправить заявку'
  }
  function clearResult() {
    state.reservation = null
    resetDelivery()
    replies.value = [blank(), blank()]
    state.result =
      state.scenario === 'race'
        ? 'Оба запроса отправятся с одним идентификатором запуска.'
        : 'При первой отправке сайт создаст ключ. При повторе отправит те же данные с тем же ключом.'
  }
  async function init() {
    state.busy = true
    state.retry = false
    state.result = 'Загружаем столы…'
    try {
      runId = crypto.randomUUID()
      const day = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString().slice(0, 10)
      state.start = day + 'T18:00'
      state.end = day + 'T20:00'
      state.tables = await available(runId, interval())
      if (!state.tables.length) throw new Error('Нет столов')
      state.tableId = state.tables[0]
      state.mode = 'PHP · PostgreSQL'
      clearResult()
    } catch (cause) {
      const error = asError(cause)
      state.mode = error.limited ? 'Ограничение частоты' : 'API недоступен'
      state.result = error.limited
        ? error.message
        : 'Сервис бронирования сейчас не отвечает. Попробуйте ещё раз.'
      state.retry = true
    } finally {
      state.busy = false
    }
  }
  async function run() {
    if (state.busy || !state.tables.length) return
    state.busy = true

    try {
      if (state.delivery) return await deliver(state.delivery, true)

      const slot = interval()
      const tableId = state.tableId
      runId = crypto.randomUUID()
      if (state.scenario === 'race') {
        await raceForTable(slot, tableId)
      } else {
        clearResult()
        // До нового запуска повторяем исходную заявку даже после сетевой ошибки. Отклонённую заявку можно исправить.
        state.delivery = { key: crypto.randomUUID(), body: { ...slot, tableId, channel: 'web' } }

        await deliver(state.delivery, false)
      }
    } catch (cause) {
      const error = asError(cause)
      state.result = error.message
    } finally {
      state.busy = false
    }
  }

  async function raceForTable(slot: Slot, tableId: number) {
    state.reservation = null

    state.result = 'Отправляем запросы…'
    // Дожидаемся обеих заявок, даже если сеть оборвала одну из них.
    const pair = await Promise.allSettled(
      channels.map(async (channel, i) => {
        status(i, 'Запрос…')
        const reply = await reserve(runId, { ...slot, tableId, channel }, { exchange: exchange(i) })
        if (reply.discarded) throw new Error('Ответ потерян')
        status(i, httpStatus(reply.code), reply.code === 409 ? 'conflict' : 'ok')
        return reply
      }),
    )
    pair.forEach((item, i) => {
      if (item.status === 'rejected') {
        const code = item.reason.status
        status(i, code ? 'HTTP ' + code : 'Нет ответа')
      }
    })
    const answers = pair.filter((item) => item.status === 'fulfilled').map((item) => item.value)
    const unexpected = answers.find(({ code }) => code !== 201 && code !== 409)
    if (unexpected) {
      throw new Error('API вернул неожиданный код ' + unexpected.code + '. Проверьте ответы обеих заявок.')
    }

    const created = answers.filter(({ code }) => code === 201)
    if (created.length === 2) {
      // При двух подтверждениях нельзя выбрать одну бронь для кнопки отмены.
      state.action = 'Новый запуск'
      state.result = 'Нарушена защита от двойной брони. Обе заявки получили 201 Created.'
      return
    }

    const [winner] = created
    const failures = pair.filter((item) => item.status === 'rejected')
    // Неизвестный результат важнее точного отказа: бронь могла сохраниться.
    const failure = failures.find((item) => !item.reason.rejected) ?? failures[0]
    if (!winner) {
      throw new Error(
        failure
          ? (failure.reason.rejected ? 'Бронь не создана. ' : 'Создание брони не подтверждено. ') +
              failure.reason.message
          : 'Стол уже занят на это время.',
      )
    }
    // Успешный ответ уже содержит всё для отмены, даже если вторая заявка осталась без ответа.
    state.reservation = winner.data
    const client = state.reservation.channel === 'web' ? 'сайт' : 'приложение'
    const outcome = failure?.reason.limited
      ? 'Вторую заявку остановило ограничение частоты, поэтому конкуренции не было. ' + failure.reason.message
      : failure
        ? 'Результат второй заявки не подтверждён. ' + failure.reason.message
        : 'Вторая заявка отклонена из-за пересечения.'
    state.result = 'Стол №' + tableId + ' забронирован через ' + client + '. ' + outcome

    state.action = 'Новый запуск'
  }

  async function deliver(delivery: Delivery, repeat: boolean) {
    const index = repeat ? 1 : 0
    const discard = !repeat && state.scenario === 'loss'
    status(index, 'Запрос…')
    state.result = repeat ? 'Повторяем заявку…' : 'Отправляем заявку…'
    state.action = discard ? 'Восстановить бронь' : 'Повторить запрос'
    if (repeat) replies.value[1].id = ''
    try {
      const reply = await reserve(runId, delivery.body, {
        key: delivery.key,
        discard,
        exchange: exchange(index),
      })
      if (reply.discarded) {
        delivery.confirmed = true
        status(0, 'Ответ потерян', 'conflict')
        state.result =
          'Сайт отбросил ответ. Номер брони неизвестен. Нажмите «Восстановить бронь», чтобы получить её по ключу.'
        return
      }
      const { code, data } = reply
      if (code === 409) {
        status(index, httpStatus(code), 'conflict')
        state.action = 'Повторить запрос'
        state.result = 'Стол уже занят на это время. Для выбора другого стола начните новый запуск.'
        return
      }
      status(index, httpStatus(code), 'ok')
      replies.value[index].id = data.id
      if (state.reservation && state.reservation.id !== data.id) {
        state.result = 'Ошибка повтора. API вернул другой UUID.'
        return
      }
      // Повтор тоже получает 201, поэтому существующую бронь узнаём по UUID или по первому, намеренно потерянному ответу.
      const known = state.reservation !== null
      state.reservation = data

      if (data.status === 'cancelled') {
        state.result = 'Бронь отменена. Повтор с тем же ключом не занял стол снова.'
      } else if (!repeat) {
        state.result = 'Бронь создана. Нажмите «Повторить запрос» и сравните UUID в двух ответах.'
      } else if (known) {
        state.result = 'UUID совпадают. API вернул ту же бронь без создания второй.'
      } else {
        state.result = delivery.confirmed
          ? 'Бронь восстановлена по ключу. API вернул существующую бронь без создания второй.'
          : 'Бронь подтверждена по ключу. Сколько бы раз ни пришла заявка, бронь будет одна.'
      }
    } catch (cause) {
      const error = asError(cause)
      status(index, error.status ? 'HTTP ' + error.status : 'Нет ответа')
      // Ограничение на повторе ничего не говорит о первой отправке: бронь могла сохраниться, поэтому ключ оставляем.
      if (error.rejected && !(error.limited && repeat)) {
        resetDelivery()
        state.result =
          'Бронь не создана. ' + error.message + (error.limited ? '' : ' Исправьте заявку и отправьте снова.')
        return
      }
      state.result = error.message + ' Можно повторить запрос с тем же ключом.'
    }
  }

  async function cancel() {
    if (state.busy || !state.reservation || state.reservation.status === 'cancelled') return
    state.busy = true
    try {
      const { id, tableId, start, end } = state.reservation
      await cancelReservation(runId, id)
      state.reservation = null

      const free = await available(runId, { restaurantId, start, end })
      state.result = free.includes(tableId)
        ? 'Бронь отменена. Стол №' + tableId + ' снова свободен.'
        : 'Бронь отменена. Стол занят другой заявкой.'
    } catch (cause) {
      const error = asError(cause)
      state.result = state.reservation
        ? (error.limited ? 'Запрос на отмену не принят. ' : 'Не удалось подтвердить отмену. ') + error.message
        : 'Бронь отменена. Не удалось проверить доступность стола. ' + error.message
    } finally {
      state.busy = false
    }
  }

  return { state, replies, clearResult, init, run, cancel }
}
