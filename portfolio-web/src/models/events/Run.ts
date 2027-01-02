export const scenarios = {
  failure_after_publish: {
    name: 'Сбой после публикации',
    description: 'Оборвать связь с базой до отметки об отправке и начислить баллы один раз',
  },
  normal: { name: 'Обычная доставка', description: 'Сохранить оплату и подтвердить получение' },
  failure_after_commit: {
    name: 'Сбой после записи',
    description: 'Закрыть соединение до подтверждения и получить событие повторно',
  },
  repeated_publication: {
    name: 'Повторная публикация',
    description: 'Отправить одно событие двумя сообщениями',
  },
  temporary_error: { name: 'Временная ошибка', description: 'Сорвать первую попытку до записи оплаты' },
  retries_exhausted: {
    name: 'Три неудачные попытки',
    description: 'Срывать каждую попытку, пока сообщение не попадёт в DLQ',
  },
  contract_violation: { name: 'Нарушение контракта', description: 'Отправить событие без номера заказа' },
} as const
export type Scenario = keyof typeof scenarios
export interface RunStep {
  step: string
  event: string
  publication: number
  delivery: number | null
  redelivered: boolean | null
  reason: string | null
  at: string
}
export interface RunHistory {
  scenario: Scenario
  status: 'processing' | 'publish_failed' | 'completed' | 'dead_lettered' | 'timed_out'
  steps: RunStep[]
  deliveries: number
  payments: number
  deadLetters: number
  loyalty: { events: number; publications: number; accruals: number; points: number } | null
}
export interface Outcome {
  history: RunHistory | null
  limited: boolean
  answered: boolean
}
