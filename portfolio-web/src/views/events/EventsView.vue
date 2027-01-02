<script setup lang="ts">
import { computed, ref, useTemplateRef, nextTick } from 'vue'
import RunJournal from '@/components/events/RunJournal.vue'
import { scenarios } from '@/models/events/Run'
import { titles, describeFlow } from '@/helpers/events'
import { isInView, scrollToStart } from '@/helpers/scroll'
import useRuns from '@/repositories/events/useRuns'
const { state, reset, publish, followRun } = useRuns()
const open = ref(false)
const toggle = useTemplateRef('toggle')
const trace = useTemplateRef('trace'),
  flow = useTemplateRef('flow')
const loyalty = useTemplateRef('loyalty'),
  delivery = useTemplateRef('delivery')
const outbox = computed(() => state.scenario === 'failure_after_publish')
const nodes = computed(() => describeFlow(state.scenario, state.history))
async function closeAfterChoice(event: MouseEvent) {
  // Стрелки тоже порождают click. При навигации с клавиатуры список остаётся открытым.
  if (!open.value || event.detail === 0) return
  open.value = false
  await nextTick()
  const button = toggle.value!
  button.focus({ preventScroll: true })
  if (!isInView(button)) scrollToStart(button)
}
function send() {
  const metrics = outbox.value ? loyalty.value : delivery.value
  if (!isInView(flow.value!, metrics!)) scrollToStart(trace.value!)
  return publish()
}
</script>

<template>
  <section id="events-panel" aria-label="События RabbitMQ">
    <h2>
      <b id="events-title">{{ titles[state.scenario] }}</b
      ><span>.</span>
    </h2>
    <p class="introtext">
      Касса сообщает об оплате заказа №731. Выберите сценарий и проследите путь события от кассы до записи в
      базе.
    </p>
    <p class="links"><a href="/events/doc">OpenAPI событий ↗</a></p>
    <div class="lab">
      <div class="floor">
        <div class="paneltitle">Событие с кассы <span>order.paid</span></div>
        <button
          type="button"
          id="scenario-toggle"
          ref="toggle"
          :aria-expanded="open"
          @click="open = !open"
          aria-controls="scenarios"
        >
          <span
            ><em>Сценарий</em><b id="scenario-name">{{ scenarios[state.scenario].name }}</b
            ><small id="scenario-about">{{ scenarios[state.scenario].description }}</small></span
          >
        </button>
        <fieldset id="scenarios">
          <legend>Сценарий доставки</legend>
          <label
            v-for="(item, id) in scenarios"
            :key="id"
            :class="{ featured: id === 'failure_after_publish' }"
            @click="closeAfterChoice"
          >
            <input name="case" type="radio" :value="id" v-model="state.scenario" @change="reset" />
            <span
              ><em v-if="id === 'failure_after_publish'">Transactional Outbox</em><b>{{ item.name }}</b
              ><small>{{ item.description }}</small></span
            ></label
          >
        </fieldset>
        <button class="button" id="publish" :disabled="state.busy" @click="send">
          <svg><use href="#play" /></svg
          ><span>{{ state.attempted ? 'Отправить ещё раз' : 'Отправить событие' }}</span>
        </button>
      </div>
      <div class="trace" ref="trace">
        <div class="paneltitle">Путь события <span id="event-mode">RabbitMQ · PostgreSQL</span></div>
        <ol id="flow" ref="flow" role="list" aria-label="Схема прохождения события">
          <li v-for="(item, i) in nodes" :key="i" :class="item.state">
            <strong>{{ item.name }}</strong
            ><small>{{ item.note }}</small>
          </li>
        </ol>
        <div class="metrics" id="delivery-metrics" ref="delivery" :hidden="outbox">
          <div>
            <strong id="delivered">{{ state.history?.deliveries ?? '—' }}</strong
            >Доставок
          </div>
          <div>
            <strong id="writes">{{ state.history?.payments ?? '—' }}</strong
            >Записей
          </div>
          <div>
            <strong id="dead-letters">{{ state.history?.deadLetters ?? '—' }}</strong
            >В DLQ
          </div>
        </div>
        <div class="metrics" id="loyalty-metrics" ref="loyalty" :hidden="!outbox">
          <div>
            <strong id="payments">{{ state.history?.payments ?? '—' }}</strong
            >Оплат
          </div>
          <div>
            <strong id="outbox-events">{{ state.history?.loyalty?.events ?? '—' }}</strong
            >Событий
          </div>
          <div>
            <strong id="publications">{{ state.history?.loyalty?.publications ?? '—' }}</strong
            >Публикаций
          </div>
          <div>
            <strong id="accruals">{{ state.history?.loyalty?.accruals ?? '—' }}</strong
            >Начислений
          </div>
          <div>
            <strong id="points">{{ state.history?.loyalty?.points ?? '—' }}</strong
            >Баллов
          </div>
        </div>
        <p class="meta" id="event-id">{{ state.eventId ? 'ID события: ' + state.eventId : '' }}</p>
        <RunJournal :history="state.history" />
        <p id="summary" role="status">{{ state.summary }}</p>
        <button type="button" class="button" id="events-retry" :hidden="!state.retry" @click="followRun">
          Проверить результат
        </button>
      </div>
    </div>
    <details class="logic">
      <summary>Когда отправлять подтверждение?</summary>
      <p>
        Сначала обработчик сохраняет оплату. Затем отправляет ACK — подтверждение для брокера. В сценарии сбоя
        обработчик после записи закрывает соединение и ничего не подтверждает. RabbitMQ сам возвращает
        сообщение в очередь и доставляет его ещё раз.
      </p>
      <p>
        Повторная доставка и повторная публикация выглядят для обработчика по-разному. При повторной доставке
        приходит то же сообщение с <code>redelivered = true</code>. При повторной публикации касса отправляет
        второе сообщение, и брокер считает его новым: <code>redelivered = false</code>. Поэтому дубль нельзя
        определять по этому флагу.
      </p>
      <p>
        После ошибки обработки сообщение возвращается в очередь и приходит снова через 1–2 секунды. После
        третьей неудачи оно попадает в DLQ — отдельную очередь для сообщений, которые не удалось обработать.
        Событие с нарушенным контрактом уходит туда сразу: повтор его не исправит.
      </p>
      <p>
        Первичный ключ по идентификатору события защищает от второй записи. Он узнаёт повтор того же события.
        Та же оплата с другим идентификатором считалась бы новой.
      </p>
      <pre><code>INSERT INTO payments (event_id, order_number, amount, currency, occurred_at, created_at)
VALUES (:event_id, :order_number, :amount, :currency, :occurred_at, :created_at)
ON CONFLICT (event_id) DO NOTHING</code></pre>
      <p>
        О записанной оплате нужно сообщить программе лояльности. Событие сохраняется в таблице outbox в той же
        транзакции, что и оплата, а в RabbitMQ его отправляет отдельный процесс. Если после публикации он не
        успел сохранить отметку, событие уйдёт ещё раз с тем же <code>message_id</code>. Первичный ключ по
        оплате не даст начислить баллы дважды.
      </p>
      <p id="event-note">
        Шаги, номера доставок и время (UTC) приходят из журнала Events API. Если база была недоступна,
        доставка в журнал не попадёт. Попадание в DLQ подтверждает отдельный обработчик, который читает эту
        очередь.
      </p>
    </details>
  </section>
</template>
