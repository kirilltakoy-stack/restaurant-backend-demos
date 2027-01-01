import assert from 'node:assert/strict';
import {spawn, execFileSync} from 'node:child_process';
import {createHash, randomInt, randomUUID} from 'node:crypto';
import {once} from 'node:events';

// Проверяет публичный Nginx: маршруты, заголовки, CSP и пределы запросов. Запускается на хосте: make production-http.
const base = process.env.PRODUCTION_URL ?? 'http://127.0.0.1:8770';
const container = process.env.PRODUCTION_NGINX ?? 'portfolio-production-nginx-1';
const uuid = version => new RegExp('^[0-9a-f]{8}-[0-9a-f]{4}-' + version + '[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$');
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
const json = {'Content-Type': 'application/json'};

// --- Адрес и контейнер заданы отдельно. До нагрузки и создания броней убеждаемся, что это один стенд:
// идентификатор ответа с указанного адреса должен появиться в журнале указанного контейнера.
const readLog = () => execFileSync('docker', ['exec', container, 'find', '/var/log/portfolio', '-name', 'access*.log', '-mmin', '-10', '-exec', 'cat', '{}', '+'], {encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'], maxBuffer: 50_000_000});
const probe = (await fetch(base + '/v1/unknown')).headers.get('x-request-id');
assert.match(probe ?? '', uuid(4), base + ' не похож на публичный Nginx: нет его X-Request-Id');
let sameStand = false;
for (let attempt = 0; attempt < 10 && !sameStand; attempt++) {
    if (attempt) await wait(300);
    sameStand = readLog().includes('request_id=' + probe);
}
assert.ok(sameStand, 'Контейнер ' + container + ' не обслуживает ' + base);
console.log('Stand OK: ' + container + ' serves ' + base + '.');

// --- Маршруты. Список должен совпадать с OpenAPI, кроме внутренних маршрутов Events.
const specs = [];
for (const docs of ['/doc', '/search/doc', '/events/doc']) specs.push(await (await fetch(base + docs + '?json')).json());
const documented = specs.flatMap(spec => Object.entries(spec.paths)
    .flatMap(([path, operations]) => Object.keys(operations).map(method => method.toUpperCase() + ' ' + path)));
const internal = ['GET /health', 'POST /v1/events'];
const open = [
    'GET /v1/reservations/{id}', 'GET /v1/runs/{id}', 'GET /v1/search', 'GET /v1/tables/availability',
    'POST /v1/reservations', 'POST /v1/reservations/{id}/cancel', 'POST /v1/runs',
];
assert.deepEqual(documented.toSorted(), [...open, ...internal].toSorted());
// Ответ 429 описан у каждой публичной операции.
for (const spec of specs) {
    const resolve = value => value?.$ref ? resolve(value.$ref.slice(2).split('/').reduce((node, key) => node[key], spec)) : value;
    for (const [path, operations] of Object.entries(spec.paths)) for (const [method, operation] of Object.entries(operations)) {
        const name = method.toUpperCase() + ' ' + path;
        if (internal.includes(name)) continue;
        const limited = resolve(operation.responses['429']);
        assert.ok(limited, name + ': в OpenAPI нет ответа 429');
        assert.equal(resolve(resolve(limited.headers?.['Retry-After'])?.schema)?.type, 'integer', name + ': Retry-After');
        const content = limited.content?.['application/json'];
        const schema = resolve(content?.schema);
        assert.deepEqual(schema?.required?.toSorted(), ['code', 'error'], name + ': схема 429');
        assert.deepEqual([schema.properties.code.type, schema.properties.error.type], ['string', 'string'], name + ': схема 429');
        assert.equal(content.example?.code, 'too_many_requests', name + ': пример 429');
    }
}

// --- Заголовки всех видов ответов.
async function inspect(method, path, status, {code, allow = null, cache = null, type = 'application/json', body, csp = 'strict', headers = {}} = {}) {
    const name = method + ' ' + path;
    const response = await fetch(base + path, {method, body, redirect: 'manual', headers: {...headers, 'X-Request-Id': 'from-client'}});
    const text = await response.text();
    const header = key => response.headers.get(key);
    assert.equal(response.status, status, name);
    // fetch склеивает повторные заголовки через запятую, поэтому точное сравнение ловит и дубли.
    assert.equal(header('x-content-type-options'), 'nosniff', name);
    assert.equal(header('x-frame-options'), 'DENY', name);
    assert.equal(header('referrer-policy'), 'strict-origin-when-cross-origin', name);
    assert.match(header('permissions-policy'), /^camera=\(\), [^]*usb=\(\)$/, name);
    assert.equal(header('strict-transport-security'), null, name);
    assert.match(header('x-request-id'), uuid('[47]'), name);
    assert.equal(header('cache-control'), cache, name);
    assert.equal(header('allow'), allow, name);
    assert.equal(header('retry-after'), null, name);
    if (status !== 304) assert.equal(header('content-type')?.split(';')[0], type, name);
    const policy = header('content-security-policy');
    assert.equal(policy.split('frame-ancestors').length, 2, name);
    assert.doesNotMatch(policy, /unsafe/, name);
    if (csp === 'strict') assert.equal(policy, "default-src 'none'; frame-ancestors 'none'", name);
    if (method === 'HEAD') assert.equal(text, '', name);
    else if (code) assert.equal(JSON.parse(text).code, code, name);
    return {text, policy, id: header('x-request-id'), etag: header('etag')};
}
// HEAD должен вернуть тот же статус и заголовки, что и GET.
async function inspectRead(path, status, expected) {
    const answer = await inspect('GET', path, status, expected);
    await inspect('HEAD', path, status, expected);
    return answer;
}
const noStore = {cache: 'no-store'};
const run = {'X-Demo-Run': randomUUID()};
const interval = '?restaurantId=1&start=2035-01-01T18:00:00Z&end=2035-01-01T20:00:00Z';
const site = await inspectRead('/', 200, {type: 'text/html', cache: 'no-cache', csp: 'site'});
assert.match(site.policy, /script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'/);
assert.doesNotMatch(site.text, /<[^>]+\s(?:style|on[a-z]+)=|<style/i);
// Браузер обновляет политику и по ответу 304.
assert.equal((await inspect('GET', '/', 304, {cache: 'no-cache', csp: 'site', headers: {'If-None-Match': site.etag}})).policy, site.policy);
await inspectRead('/index.html', 200, {type: 'text/html', cache: 'no-cache', csp: 'site'});
for (const [path, type] of [
    ['/menu.json', 'application/json'], ['/robots.txt', 'text/plain'], ['/sitemap.xml', 'text/xml'],
    ['/js/main.js', 'application/javascript'], ['/css/base.css', 'text/css'], ['/assets/stack.svg', 'image/svg+xml'], ['/assets/preview.png', 'image/png'],
]) await inspectRead(path, 200, {type, cache: 'no-cache'});
await inspectRead('/swagger/swagger-ui.css', 200, {type: 'text/css'});
await inspectRead('/swagger/swagger-ui-bundle.js', 200, {type: 'application/javascript'});
for (const docs of ['/doc', '/search/doc', '/events/doc']) {
    const {text, policy} = await inspectRead(docs, 200, {type: 'text/html', csp: 'docs'});
    const scripts = [...text.matchAll(/<script>([^]*?)<\/script>/g)].map(([, script]) => "'sha256-" + createHash('sha256').update(script).digest('base64') + "'");
    assert.equal(scripts.length, 1, docs);
    assert.deepEqual(policy.match(/'sha256-[^']+'/g), scripts, docs);
    await inspectRead(docs + '?json', 200);
}
await inspectRead('/v1/tables/availability' + interval, 200, {...noStore, headers: run});
await inspectRead('/v1/search?query=a', 200, noStore);
await inspectRead('/v1/runs/1', 422, {...noStore, code: 'validation_failed'});
await inspectRead('/v1/reservations/' + randomUUID(), 404, {...noStore, headers: run, code: 'booking_not_found'});
const missing = await inspect('GET', '/v1/unknown', 404, {...noStore, code: 'route_not_found'});
assert.match(missing.id, uuid(4));
for (const path of ['/health', '/v1/events', '/v1/runs/1/steps', '/v1/reservations/1/other', '/index.php', '/composer.json', '/js/none.js', '/web/index.html', '/DOC']) {
    await inspect('GET', path, 404, {...noStore, code: 'route_not_found'});
}
await inspect('POST', '/v1/events', 404, {...noStore, code: 'route_not_found', body: '<OrderPaid/>'});
for (const [method, path, allow] of [
    ['DELETE', '/v1/reservations', 'POST'], ['DELETE', '/v1/reservations/1', 'GET, HEAD'], ['GET', '/v1/reservations/1/cancel', 'POST'],
    ['POST', '/v1/tables/availability', 'GET, HEAD'], ['POST', '/v1/search', 'GET, HEAD'], ['GET', '/v1/runs', 'POST'], ['POST', '/v1/runs/1', 'GET, HEAD'],
    ['POST', '/doc', 'GET, HEAD'], ['POST', '/', 'GET, HEAD'], ['DELETE', '/js/main.js', 'GET, HEAD'], ['POST', '/swagger/swagger-ui.css', 'GET, HEAD'],
]) await inspect(method, path, 405, {...noStore, allow, code: 'method_not_allowed'});
await inspect('POST', '/v1/reservations', 413, {...noStore, code: 'body_too_large', body: 'x'.repeat(16 * 1024 + 1), headers: {...json, ...run}});
console.log('Routes OK: documented routes only, 429 in OpenAPI, HEAD, headers without duplicates, CSP hashes, 304, 404, 405 Allow, 413.');

// --- Пределы. Запросы отправляет curl из контейнера Nginx: каждый адрес 127.x.y.z для него отдельный посетитель.
const visitor = () => ['127', randomInt(1, 255), randomInt(0, 255), randomInt(1, 255)].join('.');
async function send(requests) {
    const config = requests.map(({from, method = 'GET', path, headers = {}, body}, index) => [
        'url = "http://127.0.0.1' + path + '"', 'interface = "' + from + '"', 'request = "' + method + '"', 'output = "/dev/null"', 'silent', 'max-time = 20',
        // Подставной адрес не должен давать отдельный предел.
        ...Object.entries({...headers, 'X-Forwarded-For': visitor()}).map(([name, value]) => 'header = "' + name + ': ' + value + '"'),
        ...(body ? ['data = ' + JSON.stringify(body)] : []),
        // Ответы приходят в любом порядке, поэтому каждый подписан номером запроса.
        'write-out = "' + index + '|%{exitcode}|%{http_code}|%header{retry-after}|%header{x-request-id}|%header{content-type}|%header{cache-control}\\n"',
    ].join('\n')).join('\nnext\n');
    const started = Date.now();
    const curl = spawn('docker', ['exec', '-i', container, 'curl', '--parallel', '--parallel-immediate', '--parallel-max', '200', '-K', '-'], {stdio: ['pipe', 'pipe', 'inherit']});
    const closed = once(curl, 'close');
    // Если curl не запустился, причину покажет код завершения, а не обрыв записи.
    curl.stdin.on('error', () => {});
    curl.stdin.end(config);
    let output = '';
    curl.stdout.setEncoding('utf8').on('data', chunk => { output += chunk; });
    const [exitCode] = await closed;
    const answers = [];
    for (const line of output.split('\n').filter(Boolean)) {
        const [index, error, status, retry, id, type, cache] = line.split('|');
        const {method = 'GET', path} = requests[index];
        assert.equal(error, '0', method + ' ' + path + ': ошибка curl ' + error);
        answers[index] = {status: Number(status), retry, id, type, cache};
    }
    assert.equal(exitCode, 0, 'docker exec curl завершился с кодом ' + exitCode);
    assert.equal(Object.keys(answers).length, requests.length, 'Ответы получены не на все запросы');
    return {answers, seconds: (Date.now() - started) / 1000};
}
// Запросы заведомо некорректны или только читают: предел они расходуют, но броней и запусков не создают.
// expected — ответ приложения, когда предел не мешает.
const limits = {
    'Booking write': {request: {method: 'POST', path: '/v1/reservations', headers: json, body: '{'}, expected: 400, rate: 5, burst: 15, all: {rate: 20, burst: 40}},
    'Booking read': {request: {path: '/v1/tables/availability'}, expected: 422, rate: 10, burst: 20, all: {rate: 40, burst: 40}},
    'Search': {request: {path: '/v1/search?price=x'}, expected: 422, rate: 10, burst: 30, all: {rate: 50, burst: 50}},
    'Run start': {request: {method: 'POST', path: '/v1/runs', headers: json, body: '{'}, expected: 400, rate: 15 / 60, burst: 5, retry: '4', all: {rate: 30 / 60, burst: 10}},
    'Run history': {request: {path: '/v1/runs/1'}, expected: 422, rate: 20, burst: 40, all: {rate: 60, burst: 60}},
    'Docs': {request: {path: '/doc'}, expected: 200, rate: 5, burst: 20, all: {rate: 20, burst: 40}},
};
function assertLimited(name, {answers, seconds}, expected, {rate, burst}, retry) {
    const passed = answers.filter(answer => answer.status === expected);
    const limited = answers.filter(answer => answer.status === 429);
    assert.equal(passed.length + limited.length, answers.length, name + ', ожидались ' + expected + ' и 429: ' + answers.map(answer => answer.status));
    assert.ok(passed.length >= burst + 1, name + ': прошло ' + passed.length);
    assert.ok(passed.length <= burst + 1 + Math.ceil(seconds * rate), name + ': прошло ' + passed.length);
    assert.ok(limited.length > 0, name);
    for (const answer of limited) {
        assert.deepEqual([answer.retry, answer.type, answer.cache], [retry, 'application/json', 'no-store'], name);
        assert.match(answer.id, uuid(4), name);
    }
    return limited[0].id;
}
const logged = [missing.id];
// Общий предел прежних запросов должен освободиться, самый долгий — у запусков.
const drain = list => wait(1000 * Math.max(...list.map(({all}) => all.burst / all.rate)) + 1000);
await drain(Object.values(limits));
await Promise.all(Object.entries(limits).map(async ([name, {request, expected, rate, burst, retry = '1'}]) => {
    const from = visitor();
    logged.push(assertLimited(name + ', один адрес', await send(Array.from({length: burst + 12}, () => ({...request, from}))), expected, {rate, burst}, retry));
    // Второй посетитель в это время не ограничен, а первый может продолжить после Retry-After.
    assert.equal((await send([{...request, from: visitor()}])).answers[0].status, expected, name + ', другой адрес');
    await wait(Number(retry) * 1000 + 200);
    assert.equal((await send([{...request, from}])).answers[0].status, expected, name + ', после Retry-After');
}));
console.log('Limits per address OK: burst, 429 body headers, Retry-After, forged X-Forwarded-For, another visitor.');

// Каждый адрес укладывается в свой предел, срабатывает только общий.
await drain(Object.values(limits));
await Promise.all(Object.entries(limits).map(async ([name, {request, expected, burst, retry = '1', all}]) => {
    const visitors = Array.from({length: Math.ceil((all.burst + 12) / burst)}, visitor);
    assertLimited(name + ', все адреса', await send(visitors.flatMap(from => Array.from({length: burst}, () => ({...request, from})))), expected, all, retry);
}));
console.log('Limits for all visitors OK.');

// Восемь посетителей с одного адреса одновременно запускают гонку.
await wait(3000);
const from = visitor();
const runs = Array.from({length: 8}, () => randomUUID());
const race = await send(runs.flatMap(id => ['web', 'app'].map(channel => ({
    from, method: 'POST', path: '/v1/reservations', headers: {...json, 'X-Demo-Run': id},
    body: JSON.stringify({restaurantId: 1, tableId: 1, channel, start: '2035-01-01T18:00:00Z', end: '2035-01-01T20:00:00Z'}),
}))));
runs.forEach((id, index) => {
    const pair = race.answers.slice(index * 2, index * 2 + 2).map(answer => answer.status);
    assert.deepEqual(pair.toSorted(), [201, 409], 'X-Demo-Run ' + id);
});
logged.push(race.answers[0].id);
console.log('Booking race OK: one 201 and one 409 in each of 8 runs from one address.');

// В журнале те же идентификаторы, что получил клиент: и от приложения, и от самого Nginx.
const log = readLog();
for (const id of logged) assert.ok(log.includes('request_id=' + id), id);
assert.ok(!log.includes('from-client'));
console.log('Access log OK: request IDs match the responses.');
