import {$, isInView, limitMessage, limitPause, scrollToStart} from './page.js';

const publish = $('#publish');
const scenarios = $('#scenarios');
const summary = $('#summary');
const scenarioToggle = $('#scenario-toggle');
const checkButton = $('#events-retry');
let scenariosOpen = false;
const pollInterval = 300;
// После ответа 429 опрашиваем реже.
const slowPollInterval = 1000;
const watchLimit = 30_000;
// Если в конце наблюдения мешает ограничение частоты, пробуем ещё несколько раз.
const extraChecks = 3;
// Номер текущего запуска. Ответы для прежних номеров опоздали и не показываются.
let currentRun = 0;
let runId = null;

const labels = {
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
    dead_lettered: ['DLQ', 'Сообщение получено из DLQ']
};
const reasons = {
    processing_error: 'ошибка обработки',
    attempts_exhausted: 'три попытки не удались',
    contract_violation: 'нарушен контракт',
    event_conflict: 'этот ID уже записан с другими данными'
};
const hints = {
    normal: 'Проследите, в какой момент брокер получит подтверждение.',
    failure_after_commit: 'Что произойдёт при сбое между записью оплаты и подтверждением доставки?',
    repeated_publication: 'Касса отправит событие дважды. Сравните флаг redelivered у обоих сообщений.',
    temporary_error: 'Первая попытка сорвётся до записи. Что сделает брокер?',
    retries_exhausted: 'Каждая попытка закончится ошибкой. Куда попадёт сообщение после третьей?',
    contract_violation: 'В событии не будет номера заказа. Есть ли смысл повторять доставку?',
    failure_after_publish: 'Издатель отправит событие, но не сохранит отметку. Сколько раз начислятся баллы?'
};
const titles = {
    normal: 'Как обрабатывается оплата',
    failure_after_commit: 'Одна оплата. Две доставки',
    repeated_publication: 'Два сообщения. Одна оплата',
    temporary_error: 'Вторая попытка успешна',
    retries_exhausted: 'Когда сообщение попадает в DLQ',
    contract_violation: 'Ошибка, которую повтор не исправит',
    failure_after_publish: 'Две публикации. Одно начисление'
};
const warnings = ['publish_failed', 'mark_lost', 'connection_closed', 'duplicate', 'retry_scheduled', 'rejected', 'dead_lettered'];

function describeStep({step, event, delivery, redelivered, reason}) {
    if (step === 'duplicate' && event === 'payment.registered') return ['DUPLICATE', 'Баллы за эту оплату уже начислены'];
    if (step !== 'delivered') {
        const [name, text] = labels[step] ?? [step, ''];
        return [name, reasons[reason] ? text + ': ' + reasons[reason] : text];
    }
    return [redelivered ? 'REDELIVER' : 'DELIVER', 'Доставка ' + delivery + ', redelivered = ' + redelivered];
}

function say(text) {
    // Повтор того же текста экранный диктор зачитал бы ещё раз.
    if (summary.textContent !== text) summary.textContent = text;
}

function metrics(delivered, writes, deadLetters) {
    $('#delivered').textContent = delivered;
    $('#writes').textContent = writes;
    $('#dead-letters').textContent = deadLetters;
}

function loyaltyMetrics(payments, loyalty) {
    $('#payments').textContent = payments;
    $('#outbox-events').textContent = loyalty?.events ?? '—';
    $('#publications').textContent = loyalty?.publications ?? '—';
    $('#accruals').textContent = loyalty?.accruals ?? '—';
    $('#points').textContent = loyalty?.points ?? '—';
}

// Два сообщения с одним событием показываем раздельно, чтобы не спутать их с повторной доставкой.
function messageTitle(history, {event, publication}) {
    if (event === 'payment.registered') return 'Событие для начисления баллов, публикация ' + publication;
    if (history.loyalty) return 'Событие кассы';
    return history.scenario === 'repeated_publication' ? 'Сообщение ' + publication : '';
}

// Узлы схемы: название, состояние и пояснение. Всё берётся из журнала, ожидаемый результат не подставляется.
function describeFlow(scenario, history) {
    const steps = history?.steps ?? [];
    const count = (step, outbox = false) =>
        steps.filter(record => record.step === step && (record.event === 'payment.registered') === outbox).length;
    const node = (name, reached, note = '', failed = false) => ({name, state: failed ? 'warn' : reached ? 'done' : '', note});
    const delivered = count('delivered');
    // Без подтверждения событие всё равно могло дойти, поэтому сверяем номера публикаций, а не общее число доставок.
    const unconfirmed = (outbox = false) => {
        const numbers = step => steps
            .filter(record => record.step === step && (record.event === 'payment.registered') === outbox)
            .map(record => record.publication);
        const received = numbers('delivered');
        return numbers('publish_failed').filter(number => !received.includes(number)).length;
    };
    const lost = unconfirmed();
    const lostOutbox = unconfirmed(true);
    const failures = count('retry_scheduled') + count('rejected');
    const flow = [
        node('Касса', steps.length > 0),
        node('RabbitMQ', count('published') || delivered, lost ? 'не подтверждено: ' + lost : delivered ? 'доставок: ' + delivered : '', lost > 0),
        node('Обработчик оплаты', delivered,
            count('connection_closed') ? 'сбой до ACK' : failures ? 'неудач: ' + failures : count('duplicate') ? 'дубль пропущен' : '',
            count('connection_closed') + failures > 0)
    ];
    if (['retries_exhausted', 'contract_violation'].includes(scenario)) {
        const dead = history?.deadLetters ?? 0;
        return [...flow, node('DLQ', dead, dead ? 'сообщений: ' + dead : '', dead > 0)];
    }
    const payments = history?.payments ?? 0;
    flow.push(node('Оплата в PostgreSQL', payments, payments ? 'записей: ' + payments : ''));
    if (scenario !== 'failure_after_publish') return flow;

    const {events = 0, publications = 0, accruals = 0, points = 0} = history?.loyalty ?? {};
    return [
        ...flow,
        node('Outbox', events, events ? 'событий: ' + events : ''),
        node('Издатель', publications, count('mark_lost', true) ? 'сбой до отметки' : '', count('mark_lost', true) > 0),
        node('RabbitMQ', publications, lostOutbox ? 'не подтверждено: ' + lostOutbox : publications ? 'публикаций: ' + publications : '', lostOutbox > 0),
        node('Loyalty', count('delivered', true), count('duplicate', true) ? 'дубль пропущен' : ''),
        node('Баллы', accruals, accruals ? 'начислено: ' + points : '')
    ];
}

function showFlow(history) {
    $('#flow').replaceChildren(...describeFlow(selectedScenario(), history).map(({name, state, note}) => {
        const li = document.createElement('li');
        const title = document.createElement('strong');
        const details = document.createElement('small');
        li.className = state;
        title.textContent = name;
        details.textContent = note;
        li.append(title, details);
        return li;
    }));
}

function selectedScenario() {
    return scenarios.querySelector('input:checked').value;
}

// Список сворачивается только на узком экране, на широком кнопка скрыта и он виден всегда.
function openScenarios(open) {
    scenariosOpen = open;
    scenarioToggle.setAttribute('aria-expanded', String(open));
}

// Стрелки клавиатуры тоже вызывают click, но с detail = 0. При выборе с клавиатуры список не закрываем.
function closeAfterChoice(event) {
    if (!scenariosOpen || event.detail === 0 || !event.target.closest('label')) return;
    openScenarios(false);
    scenarioToggle.focus({preventScroll: true});
    // Страница стала короче, и кнопка могла уйти за край экрана.
    if (!isInView(scenarioToggle)) scrollToStart(scenarioToggle);
}

function resetEvents() {
    currentRun++;
    runId = null;
    checkButton.hidden = true;
    publish.disabled = false;
    $('#steps').replaceChildren();
    $('#event-id').textContent = '';
    metrics('—', '—', '—');
    loyaltyMetrics('—', null);
    const tracksLoyalty = selectedScenario() === 'failure_after_publish';
    $('#scenario-name').textContent = scenarios.querySelector('input:checked + span b').textContent;
    $('#scenario-about').textContent = scenarios.querySelector('input:checked + span small').textContent;
    $('#events-title').textContent = titles[selectedScenario()];
    showFlow(null);
    $('#delivery-metrics').hidden = tracksLoyalty;
    $('#loyalty-metrics').hidden = !tracksLoyalty;
    $('#publish span').textContent = 'Отправить событие';
    say(hints[selectedScenario()]);
}

function showHistory(history) {
    metrics(history.deliveries, history.payments, history.deadLetters);
    showFlow(history);
    if (history.loyalty) loyaltyMetrics(history.payments, history.loyalty);
    let shownTitle = '';
    $('#steps').replaceChildren(...history.steps.flatMap(record => {
        const items = [];
        const heading = messageTitle(history, record);
        if (heading !== shownTitle) {
            shownTitle = heading;
            const title = document.createElement('li');
            title.className = 'message';
            title.textContent = heading;
            items.push(title);
        }
        const [name, text] = describeStep(record);
        const li = document.createElement('li');
        const code = document.createElement('code');
        const description = document.createElement('span');
        const time = document.createElement('time');
        code.textContent = name;
        description.textContent = text;
        if (warnings.includes(record.step)) code.className = 'warn';
        time.dateTime = record.at;
        time.textContent = record.at.slice(11, 23);
        li.append(code, description, time);
        items.push(li);
        return items;
    }));
}

async function startRun(scenario) {
    let response;
    try {
        response = await fetch('/v1/runs', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({scenario}),
            signal: AbortSignal.timeout(8000)
        });
    } catch {
        throw new Error('Ответ API не получен. Событие могло быть отправлено, но номер запуска неизвестен.');
    }
    const pause = limitPause(response);
    if (pause) throw new Error('Запуск не создан. ' + limitMessage(pause));
    const data = await response.json().catch(() => null);
    // Без подтверждения брокера запуск всё равно создан, и событие могло дойти до обработчика.
    if (data?.id && (response.status === 202 || data.code === 'event_not_confirmed')) return data;
    throw new Error(data?.error ?? 'API событий недоступен. Повторите позже.');
}

async function fetchHistory(id) {
    try {
        const response = await fetch('/v1/runs/' + encodeURIComponent(id), {signal: AbortSignal.timeout(3000)});
        return {history: response.ok ? await response.json() : null, pause: limitPause(response)};
    } catch {
        return {history: null, pause: 0};
    }
}

async function watchRun(id, isCurrent) {
    const deadline = Date.now() + watchLimit;
    let last = null;
    let limited = false;
    let answered = false;
    let interval = pollInterval;
    let checksLeft = extraChecks;
    while (isCurrent()) {
        const {history, pause} = await fetchHistory(id);
        if (!isCurrent()) break;
        limited = pause > 0;
        answered = history !== null;
        if (history) {
            last = history;
            showHistory(history);
        }
        if (['completed', 'dead_lettered', 'timed_out'].includes(history?.status)) break;
        if (Date.now() >= deadline && !(limited && checksLeft-- > 0)) break;
        if (limited) interval = slowPollInterval;
        say(limited ? 'Слишком много запросов. Проверяем реже…' :
            !history ? 'Нет связи с API. Продолжаем проверять…' :
            history.status === 'publish_failed' ? 'Брокер не подтвердил событие. Проверяем, дошло ли оно…' :
            'Обрабатываем событие…');
        await new Promise(resolve => setTimeout(resolve, limited ? pause * 1000 + Math.random() * 500 : interval));
    }
    return {history: last, limited, answered};
}

function describeResult({history, limited, answered}) {
    if (limited) return 'Итог получить не удалось: слишком много запросов. Событие могло быть обработано. Проверьте результат чуть позже.';
    if (!history) return 'Не удалось получить историю запуска. Событие могло быть обработано.';
    // Последняя проверка сорвалась, а прежняя история итога не знает: обработка могла завершиться позже.
    if (!answered) return 'Итог получить не удалось. Событие могло быть обработано. Проверьте результат чуть позже.';
    if (history.status === 'publish_failed') {
        return 'Брокер не подтвердил приём события. За 30 секунд получить подтверждение обработки не удалось.';
    }
    if (!['completed', 'dead_lettered'].includes(history.status)) return 'Обработка не завершилась за 30 секунд. Она может закончиться позже.';
    const {loyalty} = history;
    const counts = loyalty && history.status === 'completed'
        ? 'Оплат: ' + history.payments + ', исходящих событий: ' + loyalty.events + ', публикаций: ' + loyalty.publications +
            ', начислений: ' + loyalty.accruals + ', баллов: ' + loyalty.points + '.'
        : 'Доставок: ' + history.deliveries + ', записей: ' + history.payments + '.';
    if (history.status === 'dead_lettered') {
        const reason = reasons[history.steps.find(record => record.step === 'rejected')?.reason];
        return counts + ' Сообщение попало в DLQ' + (reason ? ': ' + reason : '') + '.';
    }
    // Повторная доставка ещё не дубль: первая попытка могла завершиться до записи.
    return history.steps.some(record => record.step === 'duplicate') ? counts + ' Дубль пропущен.' : counts;
}

// Следит за уже созданным запуском. Новое событие не отправляет.
async function followRun(isCurrent) {
    checkButton.hidden = true;
    publish.disabled = true;
    const outcome = await watchRun(runId, isCurrent);
    if (!isCurrent()) return;
    say(describeResult(outcome));
    checkButton.hidden = !outcome.limited && ['completed', 'dead_lettered'].includes(outcome.history?.status);
    publish.disabled = false;
}

function checkAgain() {
    const run = currentRun;
    return followRun(() => run === currentRun);
}

async function process() {
    resetEvents();
    const run = currentRun;
    const isCurrent = () => run === currentRun;
    publish.disabled = true;
    // Журнал бывает выше экрана, поэтому важна видимость схемы и показателей, а не всей панели.
    const metricsBlock = $(selectedScenario() === 'failure_after_publish' ? '#loyalty-metrics' : '#delivery-metrics');
    if (!isInView($('#flow'), metricsBlock)) scrollToStart($('#events-panel .trace'));
    say('Отправляем событие…');
    try {
        const {id, eventId} = await startRun(selectedScenario());
        if (!isCurrent()) return;
        $('#event-id').textContent = 'ID события: ' + eventId;
        runId = id;
        await followRun(isCurrent);
    } catch (error) {
        if (isCurrent()) say(error.message);
    }
    if (!isCurrent()) return;
    publish.disabled = false;
    $('#publish span').textContent = 'Отправить ещё раз';
}

export function startEvents() {
    $('#event-mode').textContent = 'RabbitMQ · PostgreSQL';
    $('#event-note').textContent = 'Шаги, номера доставок и время (UTC) приходят из журнала Events API. Если база была недоступна, доставка в журнал не попадёт. Попадание в DLQ подтверждает отдельный обработчик, который читает эту очередь.';
    scenarios.addEventListener('change', resetEvents);
    scenarios.addEventListener('click', closeAfterChoice);
    scenarioToggle.addEventListener('click', () => openScenarios(!scenariosOpen));
    publish.addEventListener('click', process);
    checkButton.addEventListener('click', checkAgain);
    resetEvents();
}
