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

// Выполняем настоящие обработчики сайта, управляя моментом ответа на каждый запрос.
const nodes = new Map();
function element(selector) {
    if (nodes.has(selector)) return nodes.get(selector);
    const node = {
        value: '', children: [],
        addEventListener(name, fn) { this[name] = fn; },
        querySelector: element,
        append(value) { this.children.push(value); },
        replaceChildren(...values) { this.children = values; },
        add() {}, focus() {}, setAttribute() {},
    };
    nodes.set(selector, node);
    return node;
}
const base = process.env.SEARCH_BASE_URL;
const query = element('#query');
const price = element('#price');
const found = element('#found');
const hits = element('#hits');
query.value = 'филаделфия';
let next, pause, ready, reply;
const loaded = new Promise(resolve => { ready = resolve; });
const document = {
    querySelector: element,
    querySelectorAll: () => [],
    createDocumentFragment: () => element(Symbol()),
    createElement: () => element(Symbol()),
};
assert.equal(await (await fetch(base + '/js/search.js')).text(), readFileSync('/web/js/search.js', 'utf8'));
let openPanel;
let menuAvailable = false;
const modules = await openPage({
    document, Option: class {},
    URLSearchParams, AbortSignal, SyntaxError, clearTimeout() {},
    setTimeout(callback, ms) { next = callback; pause = ms; ready(); },
    fetch(path, options) {
        assert.ok(options.signal instanceof AbortSignal);
        if (path === 'menu.json' && !menuAvailable) return Promise.reject(new TypeError());
        if (path === 'menu.json') return fetch(base + '/menu.json');
        assert.ok(path.startsWith('/v1/search?'));
        return reply ?? fetch(base + path);
    },
    IntersectionObserver: class {
        constructor(callback) { openPanel = () => callback([{isIntersecting: true}]); }
        observe() {}
        disconnect() {}
    },
}, 'search.js');
modules('search.js').startSearch();
await openPanel();
assert.match(found.textContent, /Не удалось открыть меню/);
assert.equal(element('#search-retry').hidden, false);
menuAvailable = true;
element('#search-retry').click();
await loaded;
await next();
assert.equal(hits.children.length, 2);
assert.match(element('#search-mode').textContent, /Meilisearch/);
assert.equal(element('#found-near').textContent, 'Найдено: 2');
query.value = 'дель';
query.input();
await next();
assert.equal(hits.children.length, 2);
assert.ok(element('strong').children.at(-1).children.some(node => node.textContent === 'дель'));
let finishOld;
reply = new Promise(resolve => { finishOld = resolve; });
query.value = 'тофу';
query.input();
const pending = next();
reply = undefined;
query.value = 'лосось';
price.value = 400;
price.input();
await next();
finishOld(Response.json({hits: []}));
await pending;
assert.equal(hits.children.length, 2);
element('#category').value = 'Супы';
element('#category').input();
await next();
assert.equal(hits.children.length, 1);
assert.equal(element('#payload').textContent, 'GET /v1/search\n  query = лосось\n  price = 400\n  category = Супы');
const [code, ...body] = element('#answer').textContent.split('\n');
assert.equal(code, 'HTTP 200');
assert.equal(JSON.parse(body.join('\n')).hits.length, 1);
for (const [failure, answer] of [
    [Promise.reject(new TypeError()), 'Ответ не получен.'],
    [Promise.reject(Object.assign(new Error(), {name: 'TimeoutError'})), 'Время ожидания ответа истекло.'],
    [new Response('<html>', {status: 502}), 'HTTP 502\nТело ответа не в формате JSON.'],
]) {
    reply = failure;
    price.input();
    await next();
    assert.equal(element('#answer').textContent, answer);
    assert.match(found.textContent, /недоступен/);
}
reply = Response.json({error: 'Сервис недоступен.', code: 'search_unavailable'}, {status: 503});
price.input();
await next();
assert.equal(hits.children.length, 0);
assert.match(found.textContent, /недоступен/);
assert.match(element('#answer').textContent, /^HTTP 503\n[^]*"code": "search_unavailable"/);
assert.equal(element('#search-retry').hidden, false);
// После 429 сайт один раз повторяет запрос сам, затем предлагает кнопку.
const limited = () => Response.json({error: 'Слишком много запросов.', code: 'too_many_requests'}, {status: 429, headers: {'Retry-After': '2'}});
reply = limited();
price.input();
await next();
assert.ok(pause >= 2000 && pause <= 2500, String(pause));
assert.match(found.textContent, /Слишком много запросов\. Повторим через 2 с/);
assert.equal(element('#search-retry').hidden, true);
reply = undefined;
await next();
assert.equal(hits.children.length, 1);
reply = limited();
price.input();
await next();
reply = limited();
await next();
assert.match(found.textContent, /Повторите через 2 с/);
assert.doesNotMatch(found.textContent, /недоступен/);
assert.equal(element('#search-retry').hidden, false);
reply = undefined;
element('#search-retry').click();
await next();
assert.equal(hits.children.length, 1);
assert.equal(element('#search-retry').hidden, true);
element('#clear').click();
await next();
assert.equal(hits.children.length, 12);
console.log('Portfolio search OK: real API, filters, delayed response, outage and reset');
