import assert from 'node:assert/strict';
import {webcrypto} from 'node:crypto';
import {readFileSync} from 'node:fs';
import {createContext, SourceTextModule} from 'node:vm';

// Загружает настоящие модули сайта в отдельный контекст. Возвращает функцию, которая отдаёт экспорт модуля по имени файла.
async function openPage(globals, entry) {
    const context = createContext(globals);
    const modules = new Map();
    const load = name => {
        if (!modules.has(name)) modules.set(name, new SourceTextModule(readFileSync('/web/js/' + name, 'utf8'), {context, identifier: name}));
        return modules.get(name);
    };
    const module = load(entry);
    await module.link(specifier => load(specifier.replace('./', '')));
    await module.evaluate();
    return name => load(name).namespace;
}

// Минимальный DOM для проверки обработчиков кнопок без браузерных зависимостей.
const nodes = new Map();
const responses = [{}, {}];
function element(selector) {
    if (!nodes.has(selector)) nodes.set(selector, {
        addEventListener(event, handler) { this[event] = handler; },
        get valueAsNumber() { return Date.parse(this.value + 'Z'); },
        querySelectorAll: () => [],
        append() {},
        setAttribute() {},
        getBoundingClientRect() { return this.rect ?? {top: 0, bottom: 300}; },
        scrollIntoView(options) { this.scrolled = options.behavior; },
    });
    return nodes.get(selector);
}
const scenarios = ['race', 'repeat', 'loss'].map(value => Object.assign(element(value), {value}));
const document = {
    querySelector: element,
    querySelectorAll: selector => selector === '.booking-scenario input' ? scenarios : responses,
    createElement: () => element('button'),
};
const reservation = {id: 'demo', channel: 'web', tableId: 1, start: '2027-01-01T18:00:00Z', end: '2027-01-01T20:00:00Z'};
const replies = [Response.json({error: 'Временная ошибка.'}, {status: 503}), Response.json({tableIds: [1]})];
const requests = [];
let live = false;
async function fetch(path, options) {
    requests.push({path, ...options});
    if (live) {
        const response = await globalThis.fetch(process.env.BOOKING_BASE_URL + path, options);
        // Только тест читает копию отброшенного ответа для независимой сверки UUID.
        if (path === '/v1/reservations') {
            const request = requests.at(-1);
            request.code = response.status;
            request.data = await response.clone().json();
            const json = response.json.bind(response);
            response.json = () => {
                request.read = true;
                return json();
            };
        }
        return response;
    }

    const reply = replies.shift();
    if (reply instanceof Error) throw reply;
    return reply;
}
let show;
let reducedMotion = false;
class IntersectionObserver {
    constructor(callback) { show = isIntersecting => callback([{isIntersecting}]); }
    observe() {}
    disconnect() {}
}
const modules = await openPage({document, fetch, crypto: webcrypto, AbortSignal, URLSearchParams, IntersectionObserver, innerHeight: 800, matchMedia: () => ({matches: reducedMotion})}, 'booking.js');
modules('booking.js').startBooking();
const {isInView} = modules('page.js');
// Пока раздел не виден, сайт к API не обращается.
show(false);
assert.equal(requests.length, 0);
await show(true);
assert.match(element('#result').textContent, /не отвечает/);
assert.equal(element('#booking-retry').hidden, false);
await element('#booking-retry').click();
assert.equal(element('#booking-retry').hidden, true);
requests.shift();
assert.equal(element('#mode').textContent, 'PHP · PostgreSQL');
element('.tables [aria-pressed=true]').value = '1';
const run = element('#run');
const cancel = element('#cancel');
const result = element('#result');
const created = () => Response.json(reservation, {status: 201});
const unavailable = () => Response.json({error: 'Временная ошибка.'}, {status: 503});

replies.push(created(), unavailable());
await run.click();
assert.equal(responses[1].textContent, 'HTTP 503');
assert.match(result.textContent, /забронирован.*Временная ошибка/);
assert.equal(cancel.hidden, false);
replies.push(Response.json({...reservation, status: 'cancelled'}), unavailable());
await cancel.click();
assert.equal(requests[3].path, '/v1/reservations/demo/cancel');
assert.match(result.textContent, /Бронь отменена/);
assert.equal(cancel.hidden, true);

replies.push(new Response('<html>', {status: 502}), Object.assign(new Error(), {name: 'TimeoutError'}));
await run.click();
assert.equal(responses[0].textContent, 'HTTP 502');
assert.equal(responses[1].textContent, 'Нет ответа');
assert.match(result.textContent, /Создание брони не подтверждено/);
assert.equal(cancel.hidden, true);

const notAllowed = () => Response.json({error: 'Слишком короткая бронь.', code: 'booking_not_allowed'}, {status: 422});
replies.push(notAllowed(), notAllowed());
await run.click();
assert.match(result.textContent, /Бронь не создана.*Слишком короткая/);
// Одна заявка точно отклонена, но результат второй неизвестен.
replies.push(notAllowed(), Object.assign(new Error(), {name: 'TimeoutError'}));
await run.click();
assert.match(result.textContent, /не подтверждено.*Время ожидания/);

replies.push(created(), Response.json({error: 'Занято'}, {status: 409}));
await run.click();
assert.match(result.textContent, /забронирован.*отклонена/);
assert.equal(cancel.hidden, false);
assert.equal(requests.length, 13);
assert.equal(requests.at(-1).headers['Idempotency-Key'], undefined);
// Сайт показывает код из ответа, даже если API ответил не тем успешным кодом, которого ждут.
replies.push(Response.json(reservation, {status: 200}), Response.json({error: 'Занято'}, {status: 409}));
await run.click();
assert.equal(responses[0].textContent, '200 OK');
assert.equal(responses[1].textContent, '409 Conflict');
assert.match(result.textContent, /забронирован/);
// Результат уже виден: страница не прокручивалась.
const trace = element('#demo-panel .trace');
assert.equal(run.scrolled ?? trace.scrolled, undefined);
// На узком экране он под кнопкой, на широком рядом с ней.
for (const [reduced, buttonRect, target, other, behavior] of [
    [false, {top: 700, bottom: 750}, run, trace, 'smooth'],
    [true, {top: 700, bottom: 750}, run, trace, 'auto'],
    [false, {top: 1000, bottom: 1050}, trace, run, 'smooth'],
]) {
    reducedMotion = reduced;
    run.rect = buttonRect;
    trace.rect = {top: 760, bottom: 1100};
    run.scrolled = trace.scrolled = undefined;
    replies.push(Response.json(reservation, {status: 200}), Response.json({error: 'Занято'}, {status: 409}));
    await run.click();
    assert.equal(target.scrolled, behavior);
    assert.equal(other.scrolled, undefined);
}
run.rect = trace.rect = undefined;
const box = (top, bottom) => ({getBoundingClientRect: () => ({top, bottom})});
assert.equal(isInView(box(0, 300), box(320, 800)), true);
assert.equal(isInView(box(-1, 300), box(320, 500)), false);
assert.equal(isInView(box(10, 300), box(320, 801)), false);
const exchange = [element('#first-exchange'), element('#second-exchange')];
assert.match(exchange[0].textContent, /^POST \/v1\/reservations\n[^]*X-Demo-Run: [0-9a-f-]{36}[^]*"tableId": 1[^]*200 OK\n[^]*"id": "demo"/);
assert.doesNotMatch(exchange[0].textContent, /Idempotency-Key/);
assert.match(exchange[1].textContent, /409 Conflict\n[^]*Занято/);
console.log('Portfolio OK: partial success, cancellation, gateway failure, timeout, conflict.');

const firstId = element('#first-id');
const secondId = element('#second-id');
const key = element('#booking-key code');
const restart = element('#restart');
function assertReplay(first, replay) {
    assert.ok(first.headers['Idempotency-Key']);
    assert.equal(first.headers['Idempotency-Key'], key.textContent);
    assert.deepEqual(replay.headers, first.headers);
    assert.equal(replay.body, first.body);
    assert.equal(replay.method, 'POST');
    assert.equal(replay.path, first.path);
}

scenarios[1].change();
assert.equal(element('#booking-title').textContent, 'Две заявки. Одна бронь');
assert.equal(exchange[0].textContent, 'Запрос ещё не отправлен.');
replies.push(Object.assign(new Error(), {name: 'TimeoutError'}), unavailable(), created());
await run.click();
const timedOut = requests.at(-1);
assert.equal(responses[0].textContent, 'Нет ответа');
assert.match(exchange[0].textContent, /Idempotency-Key: [^]*Ответ не получен/);
await run.click();
assert.equal(responses[1].textContent, 'HTTP 503');
assertReplay(timedOut, requests.at(-1));
await run.click();
assertReplay(timedOut, requests.at(-1));
assert.match(result.textContent, /подтверждена по ключу/);
assert.equal(firstId.textContent, '');
assert.equal(responses[1].textContent, '201 Created');
replies.push(Response.json(reservation, {status: 200}));
await run.click();
assert.equal(responses[1].textContent, '200 OK');

function assertEditable(index, code = 'HTTP 422') {
    assert.equal(responses[index].textContent, code);
    assert.match(result.textContent, /Бронь не создана.*Исправьте/);
    assert.equal(element('#booking-fields').disabled, false);
    assert.equal(element('#booking-key').hidden, true);
    assert.equal(key.textContent, '');
    assert.equal(restart.hidden, true);
    assert.equal(cancel.hidden, true);
    assert.equal(element('#run span').textContent, 'Отправить заявку');
}

// Отказ на повторе после таймаута тоже окончательный: первая заявка бронь не создала.
restart.click();
replies.push(Object.assign(new Error(), {name: 'TimeoutError'}), notAllowed());
await run.click();
assert.equal(element('#booking-fields').disabled, true);
await run.click();
assertEditable(1);
replies.push(Response.json({error: 'Стол не найден.', code: 'table_not_found'}, {status: 404}));
await run.click();
assertEditable(0, 'HTTP 404');
assert.equal(responses[1].textContent, 'Ожидание');

// Без известного кода результат считаем неопределённым и сохраняем ключ.
replies.push(Response.json({error: 'Ошибка.'}, {status: 422}));
await run.click();
assert.equal(element('#booking-fields').disabled, true);
assert.equal(key.textContent, requests.at(-1).headers['Idempotency-Key']);
assert.match(result.textContent, /с тем же ключом/);

// При потере ответа 409 означает, что восстанавливать нечего.
scenarios[2].change();
replies.push(Response.json({error: 'Занято', code: 'slot_unavailable'}, {status: 409}));
await run.click();
assert.equal(responses[0].textContent, '409 Conflict');
assert.equal(element('#run span').textContent, 'Повторить запрос');

// Ограничение частоты: запрос до приложения не дошёл.
const limited = (pause = '2') => Response.json({error: 'Слишком много запросов.', code: 'too_many_requests'}, {status: 429, headers: {'Retry-After': pause}});
const lost = () => Object.assign(new Error(), {name: 'TimeoutError'});
scenarios[0].change();
replies.push(created(), limited());
await run.click();
assert.deepEqual(responses.map(item => item.textContent), ['201 Created', 'HTTP 429']);
assert.match(result.textContent, /забронирован.*конкуренции не было.*через 2 с/);
assert.match(exchange[0].textContent, /"id": "demo"/);
assert.equal(cancel.hidden, false);
// Отмену тоже можно повторить: бронь и кнопка остаются.
replies.push(limited());
await cancel.click();
assert.match(result.textContent, /Запрос на отмену не принят.*через 2 с/);
assert.equal(cancel.hidden, false);
replies.push(Response.json({...reservation, status: 'cancelled'}), limited());
await cancel.click();
assert.equal(requests.at(-2).path, '/v1/reservations/demo/cancel');
assert.match(result.textContent, /Бронь отменена.*Не удалось проверить доступность.*через 2 с/);
assert.equal(cancel.hidden, true);
replies.push(limited(), limited());
await run.click();
assert.match(result.textContent, /^Бронь не создана\. Слишком много запросов/);
assert.equal(cancel.hidden, true);
for (const pair of [[limited(), lost()], [lost(), limited()]]) {
    replies.push(...pair);
    await run.click();
    assert.match(result.textContent, /не подтверждено/);
    assert.equal(cancel.hidden, true);
}
// Первую отправку остановил предел: брони нет, форма снова доступна.
scenarios[1].change();
replies.push(limited());
await run.click();
assert.equal(result.textContent, 'Бронь не создана. Слишком много запросов. Повторите через 2 с.');
assert.equal(element('#booking-fields').disabled, false);
assert.equal(key.textContent, '');
// Первый ответ потерян: бронь могла сохраниться, поэтому ограничение на повторе не сбрасывает ключ и заявку.
for (const [index, first] of [[1, lost], [2, created]]) {
    scenarios[index].change();
    replies.push(first(), limited(), created());
    await run.click();
    const original = requests.at(-1);
    await run.click();
    assertReplay(original, requests.at(-1));
    assert.equal(responses[1].textContent, 'HTTP 429');
    assert.match(result.textContent, /с тем же ключом/);
    assert.equal(element('#booking-fields').disabled, true);
    await run.click();
    assertReplay(original, requests.at(-1));
    assert.equal(responses[1].textContent, '201 Created');
}
replies.push(limited());
await element('#booking-retry').click();
assert.match(result.textContent, /через 2 с/);
assert.equal(element('#mode').textContent, 'Ограничение частоты');
assert.equal(element('#booking-retry').hidden, false);
replies.push(Response.json({tableIds: [1]}));
await element('#booking-retry').click();
assert.equal(element('#booking-retry').hidden, true);
// Без корректного Retry-After ждём секунду, слишком большое значение ограничиваем.
const {limitPause} = modules('page.js');
for (const [header, pause] of [['7', 7], ['', 1], ['soon', 1], ['900', 30]]) assert.equal(limitPause(limited(header)), pause);
assert.equal(limitPause(unavailable()), 0);
console.log('Portfolio limits OK: 201 with 429, 429 twice, 429 with a lost reply, replay, cancellation, availability.');

live = true;
const end = element('#end');
const validEnd = end.value;
for (const scenario of ['repeat', 'loss']) {
    scenarios.find(input => input.value === scenario).change();
    end.value = validEnd.slice(0, 11) + '18:15';
    await run.click();
    const rejected = requests.at(-1);
    assert.equal(rejected.code, 422);
    assert.equal(rejected.data.code, 'booking_not_allowed');
    assertEditable(0);

    end.value = validEnd;
    end.input();
    await run.click();
    const corrected = requests.at(-1);
    assert.equal(corrected.code, 201);
    assert.notEqual(corrected.headers['Idempotency-Key'], rejected.headers['Idempotency-Key']);
}
for (const scenario of ['repeat', 'loss']) {
    const previousKey = key.textContent;
    scenarios.find(input => input.value === scenario).change();
    assert.equal(element('#booking-key').hidden, true);
    assert.equal(cancel.hidden, true);
    const count = requests.length;
    await Promise.all([run.click(), run.click()]);
    assert.equal(requests.length, count + 1);
    const first = requests.at(-1);
    assert.equal(first.code, 201);
    assert.notEqual(key.textContent, previousKey);
    assert.equal(element('#booking-fields').disabled, true);
    const loss = scenario === 'loss';
    assert.equal(Boolean(first.read), !loss);
    assert.equal(firstId.textContent, loss ? '' : first.data.id);
    assert.equal(responses[0].textContent, loss ? 'Ответ потерян' : '201 Created');
    assert.equal(cancel.hidden, loss);
    // UUID из отброшенного ответа не должен попасть и в блок с запросами.
    assert.equal(exchange[0].textContent.includes(first.data.id), !loss);
    assert.equal(secondId.textContent, '');

    await run.click();
    const replay = requests.at(-1);
    assertReplay(first, replay);
    assert.equal(replay.code, 201);
    assert.deepEqual(replay.data, first.data);
    assert.equal(secondId.textContent, first.data.id);
    assert.equal(responses[1].textContent, '201 Created');
    assert.match(result.textContent, loss ? /восстановлена/ : /UUID совпадают/);
    assert.equal(cancel.hidden, false);

    await cancel.click();
    assert.match(result.textContent, /снова свободен/);
    await run.click();
    const afterCancel = requests.at(-1);
    assertReplay(first, afterCancel);
    assert.equal(afterCancel.code, 201);
    assert.equal(afterCancel.data.status, 'cancelled');
    assert.equal(afterCancel.data.id, first.data.id);
    assert.match(result.textContent, /отменена/);
    assert.equal(cancel.hidden, true);

    restart.click();
    assert.equal(element('#booking-fields').disabled, false);
    assert.equal(key.textContent, '');
    assert.equal(secondId.textContent, '');
}
console.log('Portfolio replay OK: timeout, 503, double click, rejected request editing, live 422/201, discarded response, recovery, cancellation, reset.');
