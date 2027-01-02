<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'
import { useFirstView } from '@/composables/useFirstView'
import { scrollToStart } from '@/helpers/scroll'
import TableIcon from '@/components/booking/TableIcon.vue'
import useBooking from '@/repositories/booking/useBooking'
const { state, replies, clearResult, init, run, cancel } = useBooking()
useFirstView(init)
const submit = useTemplateRef('submit'),
  trace = useTemplateRef('trace')
const disabled = computed(() => state.busy || !state.tables.length)
const ids = ['first', 'second']
const labels = computed(() =>
  state.scenario === 'race' ? ['Сайт', 'Приложение'] : ['Первая отправка', 'Повтор'],
)
const scenarios = {
  race: 'Конкуренция за стол',
  repeat: 'Повтор запроса',
  loss: 'Потеря ответа',
}
const titles = {
  race: 'Два запроса. Один стол',
  repeat: 'Две заявки. Одна бронь',
  loss: 'Ответ потерян. Бронь сохранена',
}
const hints = {
  race: 'Сайт и приложение одновременно бронируют один стол на один и тот же интервал. Выберите стол и время, затем запустите оба запроса.',
  repeat: 'Отправьте одну заявку дважды. Сравните коды HTTP и идентификаторы брони в ответах.',
  loss: 'После создания брони сайт намеренно отбросит ответ API. Повторите заявку с тем же ключом, чтобы восстановить бронь.',
}
// На узком экране результат стоит под формой. Если он не виден, прокручиваем к кнопке: так на экране останутся и она, и результат.
function revealResult(button: HTMLElement, panel: HTMLElement) {
  const { top, bottom } = panel.getBoundingClientRect()
  const visible = Math.min(bottom, innerHeight) - Math.max(top, 0)
  if (visible >= Math.min(bottom - top, innerHeight / 2)) return
  const stacked = top >= button.getBoundingClientRect().bottom
  scrollToStart(stacked ? button : panel)
}

function selectTable(table: number) {
  state.tableId = table
  clearResult()
}

function runBooking() {
  revealResult(submit.value!, trace.value!)
  return run()
}
</script>

<template>
  <section id="demo-panel" ref="panel" aria-label="Бронирование">
    <h2>
      <b id="booking-title">{{ titles[state.scenario] }}</b><span>.</span>
    </h2>
    <fieldset class="booking-scenario">
      <legend>Сценарий бронирования</legend>
      <label v-for="(label, id) in scenarios" :key="id">
        <input
          type="radio"
          name="booking"
          v-model="state.scenario"
          @change="clearResult"
          :disabled="disabled"
          :value="id"
        />{{ label }}
      </label>
    </fieldset>
    <p class="introtext" id="booking-hint">{{ hints[state.scenario] }}</p>
    <p class="links"><a href="/doc">OpenAPI бронирования ↗</a></p>
    <div class="lab">
      <div class="floor">
        <div class="paneltitle">Зал «Сад» <span>Условный ресторан</span></div>
        <fieldset id="booking-fields" :disabled="disabled || !!state.delivery" aria-label="Стол и время">
          <div class="tables" role="group" aria-label="Стол">
            <button
              v-for="table in state.tables"
              :key="table"
              type="button"
              :value="table"
              :aria-pressed="table === state.tableId"
              @click="selectTable(table)"
            >
              <TableIcon :table="table" />Стол №{{ table }}
            </button>
          </div>
          <div class="booking-time">
            <label
              >Начало, UTC<input
                id="start"
                v-model="state.start"
                @input="clearResult"
                type="datetime-local"
                required
            /></label>
            <label
              >Конец, UTC<input
                id="end"
                v-model="state.end"
                @input="clearResult"
                type="datetime-local"
                required
            /></label>
          </div>
        </fieldset>
        <button class="button" id="run" ref="submit" :disabled="disabled" @click="runBooking">
          <svg><use href="#play" /></svg><span>{{ state.action }}</span>
        </button>
        <button
          type="button"
          class="clear"
          id="restart"
          :hidden="!state.delivery"
          :disabled="state.busy"
          @click="clearResult"
        >
          Новый запуск с другим ключом ↺
        </button>
      </div>
      <div class="trace" ref="trace">
        <div class="paneltitle">
          Ответы сервиса <span id="mode">{{ state.mode }}</span>
        </div>
        <div id="booking-key" :hidden="!state.delivery">
          Idempotency-Key<code>{{ state.delivery?.key }}</code>
        </div>
        <div class="request" v-for="(reply, i) in replies" :key="i">
          <div>
            <strong :id="ids[i] + '-label'">{{ labels[i] }}</strong><small>POST /v1/reservations</small>
            <small :id="ids[i] + '-id'">{{ reply.id }}</small>
          </div>
          <code :class="reply.style">{{ reply.message }}</code>
        </div>
        <p id="result" role="status" aria-live="polite">{{ state.result }}</p>
        <button
          type="button"
          class="button"
          id="cancel"
          :hidden="!state.reservation || state.reservation.status === 'cancelled'"
          :disabled="state.busy"
          @click="cancel"
        >
          Отменить бронь
        </button>
        <button type="button" class="button" id="booking-retry" :hidden="!state.retry" @click="init">
          Повторить
        </button>
      </div>
    </div>
    <details class="logic exchange">
      <summary>Запросы и ответы</summary>
      <pre
        tabindex="0"
        role="region"
        aria-label="Первый запрос и ответ"
      ><code id="first-exchange">{{ replies[0].exchange }}</code></pre>
      <pre
        tabindex="0"
        role="region"
        aria-label="Второй запрос и ответ"
      ><code id="second-exchange">{{ replies[1].exchange }}</code></pre>
    </details>
    <details class="logic">
      <summary>Как исключить двойную бронь?</summary>
      <p>
        Оба запроса могут увидеть свободный стол. PostgreSQL проверяет пересечение при записи, поэтому из двух
        заявок проходит только одна. Отменённые брони не занимают стол.
      </p>
      <pre><code>EXCLUDE USING gist (
    run_id WITH =,
    restaurant_id WITH =,
    tstzrange(starts_at, ends_at, '[)') WITH &amp;&amp;,
    table_id WITH =
) WHERE (status = 'active')</code></pre>
      <p>
        Интервалы могут соприкасаться. Если одна бронь заканчивается в 20:00, следующая может начаться ровно в
        20:00. У каждого запуска свой идентификатор.
      </p>
      <p>
        Для повторной доставки сайт сохраняет ключ <code>Idempotency-Key</code> и параметры заявки в памяти
        страницы. В пределах одного запуска API связывает ключ с успешно созданной бронью. Повтор возвращает
        её текущее состояние, даже после отмены. Если с этим ключом изменить параметры, API ответит 422.
      </p>
      <p>
        Повтор тоже получает <code>201</code>. Если первый ответ потерялся, клиент не знает, создана ли бронь,
        и ему не нужен отдельный код для повтора. То, что бронь та же самая, видно по UUID.
      </p>
    </details>
  </section>
</template>
