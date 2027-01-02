import type { RunHistory, RunStep, Scenario, Outcome } from '@/models/events/Run'
const labels: Record<string, [string, string]> = {
  published: ['PUBLISH', 'Брокер принял событие'],
  publish_failed: ['PUBLISH', 'Брокер не подтвердил приём'],
  committed: ['COMMIT', 'Оплата записана в базу'],
  connection_closed: ['CLOSE', 'Соединение закрыто без подтверждения'],
  mark_lost: ['LOST', 'Связь с базой оборвалась, отметка об отправке не сохранена'],
  accrued: ['ACCRUE', 'Баллы начислены'],
  duplicate: ['DUPLICATE', 'Запись с таким ID уже есть'],
  ack_sent: ['ACK', 'Подтверждение отправлено'],
  retry_scheduled: ['RETRY', 'Сообщение вернулось в очередь'],
  rejected: ['REJECT', 'Сообщение отклонено'],
  dead_lettered: ['DLQ', 'Сообщение получено из DLQ'],
}
const reasons: Record<string, string> = {
  processing_error: 'ошибка обработки',
  attempts_exhausted: 'три попытки не удались',
  contract_violation: 'нарушен контракт',
  event_conflict: 'этот ID уже записан с другими данными',
}
export const hints: Record<Scenario, string> = {
  normal: 'Проследите, в какой момент брокер получит подтверждение.',
  failure_after_commit: 'Что произойдёт при сбое между записью оплаты и подтверждением доставки?',
  repeated_publication: 'Касса отправит событие дважды. Сравните флаг redelivered у обоих сообщений.',
  temporary_error: 'Первая попытка сорвётся до записи. Что сделает брокер?',
  retries_exhausted: 'Каждая попытка закончится ошибкой. Куда попадёт сообщение после третьей?',
  contract_violation: 'В событии не будет номера заказа. Есть ли смысл повторять доставку?',
  failure_after_publish: 'Издатель отправит событие, но не сохранит отметку. Сколько раз начислятся баллы?',
}
export const titles: Record<Scenario, string> = {
  normal: 'Как обрабатывается оплата',
  failure_after_commit: 'Одна оплата. Две доставки',
  repeated_publication: 'Два сообщения. Одна оплата',
  temporary_error: 'Вторая попытка успешна',
  retries_exhausted: 'Когда сообщение попадает в DLQ',
  contract_violation: 'Ошибка, которую повтор не исправит',
  failure_after_publish: 'Две публикации. Одно начисление',
}
export const warnings = [
  'publish_failed',
  'mark_lost',
  'connection_closed',
  'duplicate',
  'retry_scheduled',
  'rejected',
  'dead_lettered',
]

export function describeStep({ step, event, delivery, redelivered, reason }: RunStep) {
  if (step === 'duplicate' && event === 'payment.registered')
    return ['DUPLICATE', 'Баллы за эту оплату уже начислены']
  if (step !== 'delivered') {
    const [name, text] = labels[step] ?? [step, '']
    return [name, reasons[reason ?? ''] ? text + ': ' + reasons[reason ?? ''] : text]
  }
  return [redelivered ? 'REDELIVER' : 'DELIVER', 'Доставка ' + delivery + ', redelivered = ' + redelivered]
}

// Два сообщения с одним событием показываем раздельно, чтобы не спутать их с повторной доставкой.
export function messageTitle(history: RunHistory, { event, publication }: RunStep) {
  if (event === 'payment.registered') return 'Событие для начисления баллов, публикация ' + publication
  if (history.loyalty) return 'Событие кассы'
  return history.scenario === 'repeated_publication' ? 'Сообщение ' + publication : ''
}

// Узлы схемы: название, состояние и пояснение. Всё берётся из журнала, ожидаемый результат не подставляется.
export function describeFlow(scenario: Scenario, history: RunHistory | null) {
  const steps = history?.steps ?? []
  const count = (step: string, outbox = false) =>
    steps.filter((record) => record.step === step && (record.event === 'payment.registered') === outbox)
      .length
  const node = (name: string, reached: number | boolean, note = '', failed = false) => ({
    name,
    state: failed ? 'warn' : reached ? 'done' : '',
    note,
  })
  const delivered = count('delivered')
  // Без подтверждения событие всё равно могло дойти, поэтому сверяем номера публикаций, а не общее число доставок.
  const unconfirmed = (outbox = false) => {
    const numbers = (step: string) =>
      steps
        .filter((record) => record.step === step && (record.event === 'payment.registered') === outbox)
        .map((record) => record.publication)
    const received = numbers('delivered')
    return numbers('publish_failed').filter((number) => !received.includes(number)).length
  }
  const lost = unconfirmed()
  const lostOutbox = unconfirmed(true)
  const failures = count('retry_scheduled') + count('rejected')
  const flow = [
    node('Касса', steps.length > 0),
    node(
      'RabbitMQ',
      count('published') || delivered,
      lost ? 'не подтверждено: ' + lost : delivered ? 'доставок: ' + delivered : '',
      lost > 0,
    ),
    node(
      'Обработчик оплаты',
      delivered,
      count('connection_closed')
        ? 'сбой до ACK'
        : failures
          ? 'неудач: ' + failures
          : count('duplicate')
            ? 'дубль пропущен'
            : '',
      count('connection_closed') + failures > 0,
    ),
  ]
  if (['retries_exhausted', 'contract_violation'].includes(scenario)) {
    const dead = history?.deadLetters ?? 0
    return [...flow, node('DLQ', dead, dead ? 'сообщений: ' + dead : '', dead > 0)]
  }
  const payments = history?.payments ?? 0
  flow.push(node('Оплата в PostgreSQL', payments, payments ? 'записей: ' + payments : ''))
  if (scenario !== 'failure_after_publish') return flow

  const { events = 0, publications = 0, accruals = 0, points = 0 } = history?.loyalty ?? {}
  return [
    ...flow,
    node('Outbox', events, events ? 'событий: ' + events : ''),
    node(
      'Издатель',
      publications,
      count('mark_lost', true) ? 'сбой до отметки' : '',
      count('mark_lost', true) > 0,
    ),
    node(
      'RabbitMQ',
      publications,
      lostOutbox ? 'не подтверждено: ' + lostOutbox : publications ? 'публикаций: ' + publications : '',
      lostOutbox > 0,
    ),
    node('Loyalty', count('delivered', true), count('duplicate', true) ? 'дубль пропущен' : ''),
    node('Баллы', accruals, accruals ? 'начислено: ' + points : ''),
  ]
}

export function describeResult({ history, limited, answered }: Outcome) {
  if (limited)
    return 'Итог получить не удалось: слишком много запросов. Событие могло быть обработано. Проверьте результат чуть позже.'
  if (!history) return 'Не удалось получить историю запуска. Событие могло быть обработано.'
  // Последняя проверка сорвалась, а прежняя история итога не знает: обработка могла завершиться позже.
  if (!answered)
    return 'Итог получить не удалось. Событие могло быть обработано. Проверьте результат чуть позже.'
  if (history.status === 'publish_failed') {
    return 'Брокер не подтвердил приём события. За 30 секунд получить подтверждение обработки не удалось.'
  }
  if (!['completed', 'dead_lettered'].includes(history.status))
    return 'Обработка не завершилась за 30 секунд. Она может закончиться позже.'
  const { loyalty } = history
  const counts =
    loyalty && history.status === 'completed'
      ? 'Оплат: ' +
        history.payments +
        ', исходящих событий: ' +
        loyalty.events +
        ', публикаций: ' +
        loyalty.publications +
        ', начислений: ' +
        loyalty.accruals +
        ', баллов: ' +
        loyalty.points +
        '.'
      : 'Доставок: ' + history.deliveries + ', записей: ' + history.payments + '.'
  if (history.status === 'dead_lettered') {
    const reason = reasons[history.steps.find((record) => record.step === 'rejected')?.reason ?? '']
    return counts + ' Сообщение попало в DLQ' + (reason ? ': ' + reason : '') + '.'
  }
  // Повторная доставка ещё не дубль: первая попытка могла завершиться до записи.
  return history.steps.some((record) => record.step === 'duplicate') ? counts + ' Дубль пропущен.' : counts
}
