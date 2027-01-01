import assert from 'node:assert/strict';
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

// Выполняем настоящий скрипт сайта: сначала с живым API, затем с подменёнными ответами и временем.
const base = process.env.EVENTS_BASE_URL;
for (const name of ['main.js', 'page.js', 'events.js']) {
    assert.equal(await (await fetch(base + '/js/' + name)).text(), readFileSync('/web/js/' + name, 'utf8'));
}

async function openSite({api, clock, entry = 'events.js', tabs = [], hash = ''}) {
    const nodes = new Map();
    const element = key => {
        if (!nodes.has(key)) nodes.set(key, {
            value: '', textContent: '', children: [],
            addEventListener(name, handler) { this[name] = handler; },
            querySelector: selector => element(selector),
            append(...values) { this.children.push(...values); },
            replaceChildren(...values) { this.children = values; },
            add() {}, focus() { this.focused = true; },
            setAttribute(name, value) { this[name] = value; },
            getBoundingClientRect() { return this.outside ? {top: 900, bottom: 1200} : {top: 0, bottom: 300}; },
            scrollIntoView() { this.scrolled = true; },
        });
        return nodes.get(key);
    };
    element('input:checked').value = 'failure_after_commit';
    const modules = await openPage({
        window: {addEventListener() {}}, URLSearchParams, AbortSignal, innerHeight: 800, matchMedia: () => ({matches: false}),
        IntersectionObserver: class { observe() {} },
        document: {
            querySelector: element,
            querySelectorAll: selector => selector === '.switcher a' ? tabs : [],
            createDocumentFragment: () => element(Symbol()),
            createElement: () => element(Symbol()),
        },
        location: {hash},
        fetch: (path, options) => api(path, options),
        ...clock,
    }, entry);
    if (entry === 'events.js') modules(entry).startEvents();
    return {
        element,
        click: () => element('#publish').click(),
        choose(scenario) {
            element('input:checked').value = scenario;
            element('#scenarios').change();
        },
        summary: () => element('#summary').textContent,
        // У заголовка сообщения нет вложенных элементов, только текст.
        steps: () => element('#steps').children.map(li => (li.children[0] ?? li).textContent),
        flow: () => element('#flow').children.map(({className, children: [name, note]}) => [name.textContent, className, note.textContent]),
        texts: () => element('#steps').children.map(li => li.children[1]?.textContent),
    };
}

// Живой путь через общий Nginx, RabbitMQ и PostgreSQL.
const live = await openSite({api: (path, options) => fetch(base + path, options), clock: {Date, setTimeout}});
assert.equal(live.element('#events-title').textContent, 'Одна оплата. Две доставки');
// Выбор мышью или касанием закрывает список, стрелки клавиатуры оставляют его открытым.
const toggle = live.element('#scenario-toggle');
const choice = detail => ({detail, target: {closest: () => ({})}});
toggle.click();
assert.equal(toggle['aria-expanded'], 'true');
live.element('#scenarios').click(choice(0));
assert.equal(toggle['aria-expanded'], 'true');
live.element('#scenarios').click(choice(1));
assert.equal(toggle['aria-expanded'], 'false');
assert.equal(toggle.focused, true);
assert.equal(toggle.scrolled, undefined);
toggle.outside = true;
toggle.click();
live.element('#scenarios').click(choice(1));
assert.equal(toggle.scrolled, true);
assert.ok(live.flow().every(([, state, note]) => state === '' && note === ''));
await live.click();
assert.deepEqual(live.flow(), [
    ['Касса', 'done', ''], ['RabbitMQ', 'done', 'доставок: 2'], ['Обработчик оплаты', 'warn', 'сбой до ACK'], ['Оплата в PostgreSQL', 'done', 'записей: 1'],
]);
assert.deepEqual(live.steps(), ['PUBLISH', 'DELIVER', 'COMMIT', 'CLOSE', 'REDELIVER', 'DUPLICATE', 'ACK']);
const trace = live.element('#events-panel .trace');
assert.equal(trace.scrolled, undefined);
live.element('#loyalty-metrics').outside = true;
assert.equal(live.element('#delivered').textContent, 2);
assert.equal(live.element('#writes').textContent, 1);
assert.match(live.summary(), /Доставок: 2, записей: 1/);
assert.match(live.element('#event-id').textContent, /[0-9a-f-]{36}$/);
live.choose('normal');
assert.deepEqual(live.steps(), []);
await live.click();
// Показатели Outbox в этом сценарии скрыты, их положение не важно.
assert.equal(trace.scrolled, undefined);
assert.deepEqual(live.steps(), ['PUBLISH', 'DELIVER', 'COMMIT', 'ACK']);
assert.equal(live.summary(), 'Доставок: 1, записей: 1.');
live.choose('repeated_publication');
await live.click();
assert.deepEqual(live.steps(), [
    'Сообщение 1', 'PUBLISH', 'DELIVER', 'COMMIT', 'ACK',
    'Сообщение 2', 'PUBLISH', 'DELIVER', 'DUPLICATE', 'ACK',
]);
assert.equal(live.texts().filter(text => text === 'Доставка 1, redelivered = false').length, 2);
assert.equal(live.summary(), 'Доставок: 2, записей: 1. Дубль пропущен.');
live.choose('temporary_error');
await live.click();
assert.deepEqual(live.steps(), ['PUBLISH', 'DELIVER', 'RETRY', 'REDELIVER', 'COMMIT', 'ACK']);
assert.equal(live.summary(), 'Доставок: 2, записей: 1.');
assert.equal(live.element('#dead-letters').textContent, 0);
live.choose('retries_exhausted');
await live.click();
assert.deepEqual(live.steps(), ['PUBLISH', 'DELIVER', 'RETRY', 'REDELIVER', 'RETRY', 'REDELIVER', 'REJECT', 'DLQ']);
assert.equal(live.element('#dead-letters').textContent, 1);
assert.equal(live.summary(), 'Доставок: 3, записей: 0. Сообщение попало в DLQ: три попытки не удались.');
live.choose('contract_violation');
await live.click();
assert.deepEqual(live.steps(), ['PUBLISH', 'DELIVER', 'REJECT', 'DLQ']);
assert.match(live.texts()[2], /нарушен контракт/);
assert.deepEqual(live.flow().slice(2), [['Обработчик оплаты', 'warn', 'неудач: 1'], ['DLQ', 'warn', 'сообщений: 1']]);
assert.equal(live.summary(), 'Доставок: 1, записей: 0. Сообщение попало в DLQ: нарушен контракт.');

assert.equal(live.element('#loyalty-metrics').hidden, true);
live.choose('failure_after_publish');
assert.equal(live.element('#delivery-metrics').hidden, true);
assert.equal(live.element('#loyalty-metrics').hidden, false);
await live.click();
assert.equal(trace.scrolled, true);
assert.deepEqual(live.steps(), [
    'Событие кассы', 'PUBLISH', 'DELIVER', 'COMMIT', 'ACK',
    'Событие для начисления баллов, публикация 1', 'PUBLISH', 'LOST', 'DELIVER', 'ACCRUE', 'ACK',
    'Событие для начисления баллов, публикация 2', 'PUBLISH', 'DELIVER', 'DUPLICATE', 'ACK',
]);
assert.deepEqual(live.flow().slice(3), [
    ['Оплата в PostgreSQL', 'done', 'записей: 1'], ['Outbox', 'done', 'событий: 1'], ['Издатель', 'warn', 'сбой до отметки'],
    ['RabbitMQ', 'done', 'публикаций: 2'], ['Loyalty', 'done', 'дубль пропущен'], ['Баллы', 'done', 'начислено: 15'],
]);
assert.deepEqual(['#payments', '#outbox-events', '#publications', '#accruals', '#points'].map(id => live.element(id).textContent), [1, 1, 2, 1, 15]);
assert.equal(live.summary(), 'Оплат: 1, исходящих событий: 1, публикаций: 2, начислений: 1, баллов: 15. Дубль пропущен.');

// Каждый сценарий API есть на странице, и у каждого своя подсказка.
const page = readFileSync('/web/index.html', 'utf8');
const spec = await (await fetch(base + '/events/doc?json')).json();
const offered = [...page.matchAll(/name="case" type="radio" value="(\w+)"/g)].map(([, value]) => value);
assert.deepEqual(offered.toSorted(), spec.components.schemas.StartRun.properties.scenario.enum.toSorted());
assert.equal(new Set(offered.map(scenario => {
    live.choose(scenario);
    assert.ok(live.summary());
    assert.ok(live.element('#events-title').textContent);
    return live.summary() + live.element('#events-title').textContent;
})).size, offered.length);

// Время идёт только в паузах опроса.
function fakeClock() {
    let now = 0;
    return {
        elapsed: () => now,
        clock: {
            Date: class extends Date { static now() { return now; } },
            setTimeout(callback, ms) { now += ms; setImmediate(callback); },
        },
    };
}
const step = (name, delivery = 0) => ({step: name, delivery, redelivered: delivery > 1, at: '2030-01-01T00:00:00.000+00:00'});
const history = (status, steps = [], payments = 0) => Response.json({
    status, steps, payments, deadLetters: 0, deliveries: steps.filter(record => record.step === 'delivered').length,
});
const started = () => Response.json({id: 'run', eventId: 'event', status: 'published'}, {status: 202});
const unconfirmed = () => Response.json({error: 'Нет подтверждения.', code: 'event_not_confirmed', id: 'run', eventId: 'event'}, {status: 503});
const completed = () => history('completed', [step('delivered', 1), step('committed', 1), step('ack_sent', 1)], 1);

async function runWith(start, poll) {
    const time = fakeClock();
    let polls = 0;
    const site = await openSite({clock: time.clock, api: async (path, options) => options.method === 'POST' ? start() : poll(++polls, path)});
    await site.click();
    assert.equal(site.element('#publish').disabled, false);
    return {site, polls, elapsed: time.elapsed()};
}

// Подтверждение потерялось, но событие дошло.
let result = await runWith(unconfirmed, (poll, path) => {
    assert.equal(path, '/v1/runs/run');
    return poll < 4 ? history('publish_failed', [step('publish_failed')]) : completed();
});
assert.equal(result.polls, 4);
assert.equal(result.site.summary(), 'Доставок: 1, записей: 1.');

// Первая попытка сорвалась до записи, вторая записала оплату: доставок две, но дубля нет.
result = await runWith(started, () => history('completed', [step('delivered', 1), step('delivered', 2), step('committed', 2), step('ack_sent', 2)], 1));
assert.equal(result.site.summary(), 'Доставок: 2, записей: 1.');
// Первая доставка не попала в журнал, но дубль зафиксирован.
result = await runWith(started, () => history('completed', [step('delivered', 2), step('duplicate', 2), step('ack_sent', 2)], 1));
assert.equal(result.site.summary(), 'Доставок: 1, записей: 1. Дубль пропущен.');

// Причина отказа потеряна журналом, но попадание в DLQ подтверждено.
result = await runWith(started, () => history('dead_lettered', [step('delivered', 1), step('dead_lettered')]));
assert.equal(result.polls, 1);
assert.equal(result.site.summary(), 'Доставок: 1, записей: 0. Сообщение попало в DLQ.');

// Подтверждения обработки нет: через 30 секунд опрос прекращается, но сайт не утверждает, что событие не дошло.
result = await runWith(unconfirmed, () => history('publish_failed', [step('publish_failed')]));
assert.equal(result.elapsed, 30_000);
assert.match(result.site.summary(), /получить подтверждение обработки не удалось/);
assert.doesNotMatch(result.site.summary(), /не дошло/);

// Первая публикация обработана, вторая осталась без подтверждения. Обработка первой не скрывает потерю второй.
const second = record => ({...record, publication: 2});
const first = [step('published'), step('delivered', 1), step('committed', 1), step('ack_sent', 1)].map(record => ({...record, publication: 1}));
result = await runWith(started, () => history('publish_failed', [...first, second(step('publish_failed'))], 1));
assert.deepEqual(result.site.flow()[1], ['RabbitMQ', 'warn', 'не подтверждено: 1']);
// Подтверждение потерялось, но сообщение дошло.
result = await runWith(started, () => history('completed', [...first, second(step('publish_failed')), second(step('delivered', 1)), second(step('duplicate', 1)), second(step('ack_sent', 1))], 1));
assert.deepEqual(result.site.flow()[1], ['RabbitMQ', 'done', 'доставок: 2']);

// Связь пропала на время опроса, а затем совсем.
result = await runWith(started, poll => {
    if (poll === 1) throw new TypeError();
    return poll === 2 ? new Response('<html>', {status: 502}) : completed();
});
assert.equal(result.site.summary(), 'Доставок: 1, записей: 1.');
result = await runWith(started, () => { throw new TypeError(); });
assert.equal(result.elapsed, 30_000);
assert.match(result.site.summary(), /Не удалось получить историю/);

result = await runWith(started, () => history('timed_out', [step('published')]));
assert.equal(result.polls, 1);
assert.match(result.site.summary(), /может закончиться позже/);

// Ограничение частоты — не обрыв связи: ждём Retry-After, опрашиваем реже и получаем итог.
const limited = (pause = '2') => Response.json({error: 'Слишком много запросов.', code: 'too_many_requests'}, {status: 429, headers: {'Retry-After': pause}});
result = await runWith(started, poll => poll === 1 ? limited() : poll < 4 ? history('processing') : completed());
assert.equal(result.polls, 4);
assert.ok(result.elapsed >= 4000 && result.elapsed <= 4500, String(result.elapsed));
assert.equal(result.site.summary(), 'Доставок: 1, записей: 1.');
assert.equal(result.site.element('#events-retry').hidden, true);
// Предел мешал до конца наблюдения: итог доступен по тому же запуску, новое событие не отправляется.
let blocked = true;
let starts = 0;
result = await runWith(() => { starts++; return started(); }, (poll, path) => {
    assert.equal(path, '/v1/runs/run');
    return blocked ? limited('5') : completed();
});
assert.ok(result.elapsed >= 45_000 && result.elapsed <= 52_000, String(result.elapsed));
assert.match(result.site.summary(), /слишком много запросов/);
assert.doesNotMatch(result.site.summary(), /связи/);
assert.equal(result.site.element('#events-retry').hidden, false);
blocked = false;
await result.site.element('#events-retry').click();
assert.equal(starts, 1);
assert.equal(result.site.summary(), 'Доставок: 1, записей: 1.');
assert.equal(result.site.element('#events-retry').hidden, true);
assert.equal(result.site.element('#publish').disabled, false);
result.site.choose('normal');
assert.equal(result.site.element('#events-retry').hidden, true);
// Последняя проверка сорвалась: прежний статус processing не означает, что обработка не завершилась.
const lost = () => { throw new TypeError(); };
for (const interrupted of [
    poll => poll === 1 ? history('processing') : poll < 8 ? limited('5') : lost(),
    poll => poll === 1 ? history('processing') : lost(),
    poll => poll === 1 ? history('processing') : new Response('<html>', {status: 502}),
]) {
    let restored = false;
    starts = 0;
    result = await runWith(() => { starts++; return started(); }, (poll, path) => {
        assert.equal(path, '/v1/runs/run');
        return restored ? completed() : interrupted(poll);
    });
    assert.ok(result.elapsed >= 30_000, String(result.elapsed));
    assert.equal(result.site.summary(), 'Итог получить не удалось. Событие могло быть обработано. Проверьте результат чуть позже.');
    assert.equal(result.site.element('#events-retry').hidden, false);
    restored = true;
    await result.site.element('#events-retry').click();
    assert.equal(starts, 1);
    assert.equal(result.site.summary(), 'Доставок: 1, записей: 1.');
    assert.equal(result.site.element('#events-retry').hidden, true);
}
// Если последняя проверка подтвердила processing, об этом и сообщаем.
result = await runWith(started, () => history('processing'));
assert.match(result.site.summary(), /не завершилась за 30 секунд/);
assert.equal(result.site.element('#events-retry').hidden, false);
result = await runWith(() => limited('4'), () => assert.fail('Unexpected polling'));
assert.equal(result.site.summary(), 'Запуск не создан. Слишком много запросов. Повторите через 4 с.');
assert.equal(result.site.element('#events-retry').hidden, true);

// Без номера запуска опрашивать нечего.
for (const [start, message] of [
    [() => { throw new TypeError(); }, /Ответ API не получен/],
    [() => new Response('<html>', {status: 502}), /API событий недоступен/],
    [() => Response.json({error: 'Сервис недоступен.', code: 'service_unavailable'}, {status: 503}), /Сервис недоступен/],
]) {
    result = await runWith(start, () => assert.fail('Unexpected polling'));
    assert.match(result.site.summary(), message);
}

// Ответы прежнего запуска приходят после смены сценария.
for (const late of ['start', 'history']) {
    let finish, reached;
    const pending = new Promise(resolve => { finish = resolve; });
    const waiting = new Promise(resolve => { reached = resolve; });
    const site = await openSite({clock: fakeClock().clock, api: async (path, {method}) => {
        if ((method === 'POST') === (late === 'start')) {
            reached();
            return pending;
        }
        return started();
    }});
    const click = site.click();
    await waiting;
    site.choose('normal');
    const summary = site.summary();
    finish(late === 'start' ? started() : completed());
    await click;
    assert.deepEqual(site.steps(), []);
    assert.equal(site.summary(), summary);
    assert.equal(site.element('#event-id').textContent, '');
    assert.equal(site.element('#publish').disabled, false);
}
// Точка входа связывает все модули и открывает вкладку из адреса страницы.
const tabs = ['#demo', '#search', '#events'].map(hash => ({
    hash,
    addEventListener() {},
    setAttribute() { this.current = true; },
    removeAttribute() { this.current = false; },
}));
const whole = await openSite({entry: 'main.js', tabs, hash: '#search', api: () => assert.fail('Unexpected request'), clock: {}});
assert.deepEqual(tabs.map(tab => tab.current), [false, true, false]);
assert.deepEqual(tabs.map(tab => whole.element(tab.hash + '-panel').hidden), [true, false, true]);
for (const button of ['#booking-retry', '#search-retry', '#publish']) assert.ok(whole.element(button).click);
console.log('Portfolio events OK: tabs, live scenarios, lost confirmation, 30 s limit, outages, rate limits, late responses.');
