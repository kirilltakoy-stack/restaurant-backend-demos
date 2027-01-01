import {$, limitMessage, limitPause, onFirstView, scrollToStart} from './page.js';

const controls = $('#demo-panel');
const scenarios = document.querySelectorAll('.booking-scenario input');
const raceHint = $('#booking-hint').textContent;
const restart = $('#restart');
const runButton = $('#run');
const result = $('#result');
const responses = [...document.querySelectorAll('.request code')];
const channels = ['web', 'app'];
const cancelButton = $('#cancel');
const retryButton = $('#booking-retry');
const exchanges = [$('#first-exchange'), $('#second-exchange')];
const start = $('#start');
const end = $('#end');
const restaurantId = 1; // Демонстрационный зал из миграции.
const endpoint = '/v1/reservations';
// При этих ошибках бронь точно не создана, и повтор тех же данных даст тот же ответ.
const rejections = ['validation_failed', 'booking_not_allowed', 'table_not_found'];
const titles = {
    race: 'Два запроса. Один стол',
    repeat: 'Две заявки. Одна бронь',
    loss: 'Ответ потерян. Бронь сохранена'
};
let scenario = 'race';
let delivery;
let runId;
let reservation;
let busy = false;

function buildOptions(container, options, selected, title, draw) {
    for (const value of options) {
        const button = document.createElement('button');
        button.type = 'button';
        button.value = value;
        button.setAttribute('aria-pressed', String(value === selected));
        button.innerHTML = draw(value) + title(value);
        button.addEventListener('click', () => {
            if (busy) return;
            for (const item of container.children) {
                item.setAttribute('aria-pressed', String(item === button));
            }
            clearResult();
        });
        container.append(button);
    }
}

function table(number) {
    const seats = number === 1 ? [0, 180] : number === 2 ? [0, 90, 180, 270] : [0, 60, 120, 180, 240, 300];
    const chairs = seats.map(angle => '<rect x="-9" y="-35" width="18" height="9" rx="4" fill="currentColor" transform="rotate(' + angle + ')"/>').join('');
    return '<svg viewBox="-39 -39 78 78" aria-hidden="true">' + chairs +
        '<circle r="22"/><text y="6" fill="currentColor" stroke="none" text-anchor="middle" font-size="18">' + number + '</text></svg>';
}

function status(index, message, style = '') {
    responses[index].textContent = message;
    responses[index].className = style;
}

function interval() {
    if (!start.value || !end.value || start.valueAsNumber >= end.valueAsNumber) {
        throw new Error('Проверьте время начала и окончания.');
    }
    // datetime-local хранит введённые часы без смещения. В демо трактуем их как UTC.
    const utc = input => new Date(input.valueAsNumber).toISOString().replace('.000Z', 'Z');
    return {restaurantId, start: utc(start), end: utc(end)};
}

// Возвращает форму к редактированию. Следующая отправка получит новый ключ.
function resetDelivery() {
    delivery = null;
    restart.hidden = true;
    $('#booking-fields').disabled = false;
    $('#booking-key').hidden = true;
    $('#booking-key code').textContent = '';
    $('#run span').textContent = scenario === 'race' ? 'Отправить два запроса' : 'Отправить заявку';
}

function clearResult() {
    reservation = null;
    cancelButton.hidden = true;
    resetDelivery();
    $('#first-id').textContent = '';
    $('#second-id').textContent = '';
    const race = scenario === 'race';
    $('#first-label').textContent = race ? 'Сайт' : 'Первая отправка';
    $('#second-label').textContent = race ? 'Приложение' : 'Повтор';
    responses.forEach((_, i) => status(i, 'Ожидание'));
    for (const exchange of exchanges) exchange.textContent = 'Запрос ещё не отправлен.';
    result.textContent = race
        ? 'Оба запроса отправятся с одним идентификатором запуска.'
        : 'При первой отправке сайт создаст ключ. При повторе отправит те же данные с тем же ключом.';
}

function lock(value) {
    busy = value;
    controls.querySelectorAll('input,button').forEach(element => element.disabled = value);
}

// Показываем код из ответа сервера, а не ожидаемый. HTTP/2 не передаёт текст статуса, поэтому подписи свои.
function httpStatus(code) {
    const names = {200: 'OK', 201: 'Created', 409: 'Conflict'};
    return names[code] ? code + ' ' + names[code] : 'HTTP ' + code;
}

async function request(path, method = 'GET', body = undefined, {key, discard = false, exchange} = {}) {
    const headers = {'Content-Type': 'application/json', 'X-Demo-Run': runId};
    if (key) headers['Idempotency-Key'] = key;
    const sent = [method + ' ' + path, ...Object.entries(headers).map(([name, value]) => name + ': ' + value)].join('\n') +
        '\n\n' + JSON.stringify(body, null, 2);
    const show = answer => {
        if (exchange) exchange.textContent = sent + '\n\n— Ответ —\n' + answer;
    };
    show('Ждём…');
    let answered = false;
    try {
        const response = await fetch(path, {
            method, headers,
            body: JSON.stringify(body), signal: AbortSignal.timeout(8000)
        });
        // Имитируем потерю только после успешной записи. UUID из первого ответа не читаем.
        if (discard && response.ok) {
            await response.body?.cancel();
            answered = true;
            show(httpStatus(response.status) + '\nСайт отбросил тело ответа, не читая его.');
            return {discarded: true};
        }
        const json = /^application\/json\b/i.test(response.headers.get('content-type') ?? '');
        const data = json ? await response.json() : null;
        answered = true;
        show(httpStatus(response.status) + '\n' + (data ? JSON.stringify(data, null, 2) : 'Тело ответа не в формате JSON.'));
        const conflict = path === endpoint && response.status === 409;
        if (!response.ok && !conflict) {
            // Запрос сверх предела до приложения не дошёл и сам ничего не изменил.
            const pause = limitPause(response);
            const error = new Error(pause ? limitMessage(pause) : data?.error || 'Ошибка API.');
            error.status = response.status;
            error.limited = pause > 0;
            error.rejected = error.limited || rejections.includes(data?.code);
            throw error;
        }
        if (!data) throw new Error('Не удалось прочитать ответ API.');
        return {code: response.status, data};
    } catch (error) {
        if (!answered) show('Ответ не получен или не прочитан.');
        if (error.name === 'TimeoutError') throw new Error('Время ожидания ответа истекло.');
        if (error instanceof SyntaxError) throw new Error('Не удалось прочитать ответ API.');
        if (error instanceof TypeError) throw new Error('Нет связи с API.');
        throw error;
    }
}

async function available(slot) {
    const {data} = await request('/v1/tables/availability?' + new URLSearchParams(slot));
    return data.tableIds;
}

// На узком экране результат стоит под формой. Если он не виден, прокручиваем к кнопке: так на экране останутся и она, и результат.
function revealResult(button, panel) {
    const {top, bottom} = panel.getBoundingClientRect();
    const visible = Math.min(bottom, innerHeight) - Math.max(top, 0);
    if (visible >= Math.min(bottom - top, innerHeight / 2)) return;
    const stacked = top >= button.getBoundingClientRect().bottom;
    scrollToStart(stacked ? button : panel);
}

async function run() {
    if (busy) return;
    lock(true);
    revealResult(runButton, $('#demo-panel .trace'));
    try {
        if (delivery) return await deliver(true);

        const slot = interval();
        const tableId = Number($('.tables [aria-pressed=true]').value);
        runId = crypto.randomUUID();
        if (scenario === 'race') {
            await raceForTable(slot, tableId);
        } else {
            clearResult();
            // До нового запуска повторяем исходную заявку даже после сетевой ошибки. Отклонённую заявку можно исправить.
            delivery = {key: crypto.randomUUID(), body: {...slot, tableId, channel: 'web'}};
            $('#booking-key code').textContent = delivery.key;
            $('#booking-key').hidden = false;
            $('#booking-fields').disabled = true;
            restart.hidden = false;
            await deliver(false);
        }
    } catch (error) {
        result.textContent = error.message;
    } finally {
        lock(false);
    }
}

async function raceForTable(slot, tableId) {
    reservation = null;
    cancelButton.hidden = true;
    result.textContent = 'Отправляем запросы…';
    // Дожидаемся обеих заявок, даже если сеть оборвала одну из них.
    const pair = await Promise.allSettled(channels.map(async (channel, i) => {
        status(i, 'Запрос…');
        const reply = await request(endpoint, 'POST', {...slot, tableId, channel}, {exchange: exchanges[i]});
        status(i, httpStatus(reply.code), reply.code === 409 ? 'conflict' : 'ok');
        return reply;
    }));
    pair.forEach((item, i) => {
        if (item.status === 'rejected') {
            const code = item.reason.status;
            status(i, code ? 'HTTP ' + code : 'Нет ответа');
        }
    });
    const answers = pair.filter(item => item.status === 'fulfilled').map(item => item.value);
    const winner = answers.find(answer => answer.code !== 409);
    const failures = pair.filter(item => item.status === 'rejected');
    // Неизвестный результат важнее точного отказа: бронь могла сохраниться.
    const failure = failures.find(item => !item.reason.rejected) ?? failures[0];
    if (!winner) {
        throw new Error(failure
            ? (failure.reason.rejected ? 'Бронь не создана. ' : 'Создание брони не подтверждено. ') + failure.reason.message
            : 'Стол уже занят на это время.');
    }
    // Успешный ответ уже содержит всё для отмены, даже если вторая заявка осталась без ответа.
    reservation = winner.data;
    const client = reservation.channel === 'web' ? 'сайт' : 'приложение';
    const outcome = failure?.reason.limited
        ? 'Вторую заявку остановило ограничение частоты, поэтому конкуренции не было. ' + failure.reason.message
        : failure
        ? 'Результат второй заявки не подтверждён. ' + failure.reason.message
        : 'Вторая заявка отклонена из-за пересечения.';
    result.textContent = 'Стол №' + tableId + ' забронирован через ' + client + '. ' + outcome;
    cancelButton.hidden = false;
    $('#run span').textContent = 'Новый запуск';
}

async function deliver(repeat) {
    const index = repeat ? 1 : 0;
    const discard = !repeat && scenario === 'loss';
    status(index, 'Запрос…');
    result.textContent = repeat ? 'Повторяем заявку…' : 'Отправляем заявку…';
    $('#run span').textContent = discard ? 'Восстановить бронь' : 'Повторить запрос';
    if (repeat) $('#second-id').textContent = '';
    try {
        const reply = await request(endpoint, 'POST', delivery.body, {key: delivery.key, discard, exchange: exchanges[index]});
        if (reply.discarded) {
            delivery.confirmed = true;
            status(0, 'Ответ потерян', 'conflict');
            result.textContent = 'Сайт отбросил ответ. Номер брони неизвестен. Нажмите «Восстановить бронь», чтобы получить её по ключу.';
            return;
        }
        const {code, data} = reply;
        if (code === 409) {
            status(index, httpStatus(code), 'conflict');
            $('#run span').textContent = 'Повторить запрос';
            result.textContent = 'Стол уже занят на это время. Для выбора другого стола начните новый запуск.';
            return;
        }
        status(index, httpStatus(code), 'ok');
        $(repeat ? '#second-id' : '#first-id').textContent = data.id;
        if (reservation && reservation.id !== data.id) {
            result.textContent = 'Ошибка повтора. API вернул другой UUID.';
            return;
        }
        // Повтор тоже получает 201, поэтому существующую бронь узнаём по UUID или по первому, намеренно потерянному ответу.
        const known = reservation !== null;
        reservation = data;
        cancelButton.hidden = data.status === 'cancelled';
        if (data.status === 'cancelled') {
            result.textContent = 'Бронь отменена. Повтор с тем же ключом не занял стол снова.';
        } else if (!repeat) {
            result.textContent = 'Бронь создана. Нажмите «Повторить запрос» и сравните UUID в двух ответах.';
        } else if (known) {
            result.textContent = 'UUID совпадают. API вернул ту же бронь без создания второй.';
        } else {
            result.textContent = delivery.confirmed
                ? 'Бронь восстановлена по ключу. API вернул существующую бронь без создания второй.'
                : 'Бронь подтверждена по ключу. Сколько бы раз ни пришла заявка, бронь будет одна.';
        }
    } catch (error) {
        status(index, error.status ? 'HTTP ' + error.status : 'Нет ответа');
        // Ограничение на повторе ничего не говорит о первой отправке: бронь могла сохраниться, поэтому ключ оставляем.
        if (error.rejected && !(error.limited && repeat)) {
            resetDelivery();
            result.textContent = 'Бронь не создана. ' + error.message + (error.limited ? '' : ' Исправьте заявку и отправьте снова.');
            return;
        }
        result.textContent = error.message + ' Можно повторить запрос с тем же ключом.';
    }
}

async function cancel() {
    if (busy || !reservation || reservation.status === 'cancelled') return;
    lock(true);
    try {
        const {id, tableId, start, end} = reservation;
        await request(endpoint + '/' + id + '/cancel', 'POST');
        reservation = null;
        cancelButton.hidden = true;
        const free = await available({restaurantId, start, end});
        result.textContent = free.includes(tableId)
            ? 'Бронь отменена. Стол №' + tableId + ' снова свободен.'
            : 'Бронь отменена. Стол занят другой заявкой.';
    } catch (error) {
        result.textContent = reservation
            ? (error.limited ? 'Запрос на отмену не принят. ' : 'Не удалось подтвердить отмену. ') + error.message
            : 'Бронь отменена. Не удалось проверить доступность стола. ' + error.message;
    } finally {
        lock(false);
    }
}

async function init() {
    lock(true);
    retryButton.hidden = true;
    result.textContent = 'Загружаем столы…';
    try {
        runId = crypto.randomUUID();
        // На сегодня вечером бронь может оказаться в прошлом, поэтому предлагаем завтрашний день.
        const day = new Date(Date.now() + 24 * 60 * 60 * 1000).toISOString().slice(0, 10);
        start.value = day + 'T18:00';
        end.value = day + 'T20:00';
        const tables = await available(interval());
        if (!tables.length) throw new Error('Нет столов');
        buildOptions($('.tables'), tables, tables[0], n => 'Стол №' + n, table);
        $('#mode').textContent = 'PHP · PostgreSQL';
        start.addEventListener('input', clearResult);
        end.addEventListener('input', clearResult);
        for (const input of scenarios) {
            input.checked = input.value === scenario;
            input.addEventListener('change', () => {
                scenario = input.value;
                const hints = {
                    race: raceHint,
                    repeat: 'Отправьте одну заявку дважды. Сравните коды HTTP и идентификаторы брони в ответах.',
                    loss: 'После создания брони сайт намеренно отбросит ответ API. Повторите заявку с тем же ключом, чтобы восстановить бронь.'
                };
                $('#booking-title').textContent = titles[scenario];
                $('#booking-hint').textContent = hints[scenario];
                clearResult();
            });
        }
        restart.addEventListener('click', clearResult);
        runButton.addEventListener('click', run);
        cancelButton.addEventListener('click', cancel);
        clearResult();
        lock(false);
    } catch (error) {
        $('#mode').textContent = error.limited ? 'Ограничение частоты' : 'API недоступен';
        result.textContent = error.limited ? error.message : 'Сервис бронирования сейчас не отвечает. Попробуйте ещё раз.';
        retryButton.hidden = retryButton.disabled = false;
    }
}

export function startBooking() {
    retryButton.addEventListener('click', init);
    onFirstView(controls, init);
}
