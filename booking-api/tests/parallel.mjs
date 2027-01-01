import assert from 'node:assert/strict';
import {randomUUID} from 'node:crypto';
import {existsSync} from 'node:fs';
import {checkOpenApi} from './openapi.mjs';

const base = process.env.BOOKING_BASE_URL;
assert.ok(base, 'Run this test in the php-cli container');
const portfolio = existsSync('/web/index.html');
const runId = randomUUID();
const headers = {'X-Demo-Run': runId, 'Content-Type': 'application/json'};
const path = '/v1/reservations';
const availabilityPath = '/v1/tables/availability';
const slot = {restaurantId: 1, start: '2035-01-01T18:00:00Z', end: '2035-01-01T20:00:00Z'};
const send = (channel, tableId, requestHeaders = headers) => fetch(base + path, {
    method: 'POST', headers: requestHeaders, body: JSON.stringify({...slot, tableId, channel}),
});
async function availability(interval = slot, requestHeaders = headers) {
    const response = await fetch(base + availabilityPath + '?' + new URLSearchParams(interval), {headers: requestHeaders});
    assert.equal(response.status, 200);
    return (await response.json()).tableIds;
}

async function get(resource, status, encoding = 'gzip') {
    const response = await fetch(base + resource, {
        redirect: 'manual',
        headers: {'Accept-Encoding': encoding},
    });
    assert.equal(response.status, status, resource);
    assert.equal(response.headers.get('server'), 'nginx', resource);
    assert.equal(response.headers.get('x-content-type-options'), 'nosniff', resource);
    return response;
}

function assertGzip(response) {
    assert.equal(response.headers.get('content-encoding'), 'gzip', response.url);
    assert.match(response.headers.get('vary') ?? '', /\bAccept-Encoding\b/i, response.url);
}

const root = await get('/', portfolio ? 200 : 302);
if (portfolio) {
    assertGzip(root);
    // После обновления сайта старая страница ссылалась бы на удалённые файлы.
    for (const page of [root, await get('/index.html', 200)]) assert.equal(page.headers.get('cache-control'), 'no-cache');
    const html = await root.text();
    assert.match(html, /id="demo"/);
    // Политика CSP публичного стенда запрещает встроенные стили, обработчики и скрипты. JSON-LD не исполняется.
    assert.doesNotMatch(html, /<[^>]+\s(?:style|on[a-z]+)=/i);
    assert.doesNotMatch(html, /<style/i);
    for (const [tag] of html.matchAll(/<script[^>]*>/g)) assert.match(tag, /type="application\/ld\+json"|src="js\//);
    // Адрес сайта записан в нескольких местах. При смене домена все они должны совпасть.
    const meta = name => html.match(new RegExp('<meta (?:property|name)="' + name + '" content="([^"]+)"'))?.[1];
    const site = html.match(/<link rel="canonical" href="([^"]+)"/)[1];
    assert.equal(meta('og:url'), site);
    assert.equal(JSON.parse(html.match(/<script type="application\/ld\+json">(.*?)<\/script>/)[1]).url, site);
    assert.ok((await (await get('/robots.txt', 200)).text()).includes('Sitemap: ' + site + 'sitemap.xml'));
    assert.ok((await (await get('/sitemap.xml', 200)).text()).includes('<loc>' + site + '</loc>'));
    assert.ok(meta('og:image').startsWith(site));
    const preview = await get('/' + meta('og:image').slice(site.length), 200);
    assert.equal(preview.headers.get('content-type'), 'image/png');
    const image = Buffer.from(await preview.arrayBuffer());
    assert.deepEqual([image.readUInt32BE(16), image.readUInt32BE(20)], [1200, 630]);
    await get('/' + html.match(/rel="apple-touch-icon" href="([^"]+)"/)[1], 200);
} else {
    assert.equal(root.headers.get('location'), '/doc');
}

const assets = ['/doc', '/swagger/swagger-ui-bundle.js', '/swagger/swagger-ui.css'];
if (portfolio) assets.push('/menu.json', '/assets/stack.svg', ...['base', 'portfolio', 'demos'].map(name => '/css/' + name + '.css'),
    ...['main', 'page', 'booking', 'search', 'events'].map(name => '/js/' + name + '.js'));
for (const resource of assets) {
    const response = await get(resource, 200);
    const text = await response.text();
    // Файлы короче 1024 байт Nginx не сжимает.
    if (/\.(css|js|svg)$/.test(resource) && Buffer.byteLength(text) >= 1024) assertGzip(response);
    assert.ok(text.length > 100, resource);
    if (resource === '/doc') {
        assert.match(response.headers.get('content-type') ?? '', /^text\/html\b/);
        assert.match(text, /url:\s*['"]\/doc\?json['"]/);
        assert.match(text, /validatorUrl:\s*null/);
        assert.ok(text.includes('/swagger/swagger-ui-bundle.js') && text.includes('/swagger/swagger-ui.css'));
    }
    if (resource === '/swagger/swagger-ui.css') {
        // fetch распаковывает gzip, поэтому можно сравнить содержимое напрямую.
        const plain = await get(resource, 200, 'identity');
        assert.equal(plain.headers.has('content-encoding'), false);
        assert.ok((await plain.text()) === text, 'Swagger CSS differs after decompression');
    }
}
for (const resource of ['/composer.json', '/vendor/autoload.php', '/index.php']) {
    await get(resource, 404);
}

for (const extension of ['css', 'js', 'svg']) {
    for (const folder of portfolio ? ['/', '/js/'] : ['/']) {
        const missing = await get(folder + 'missing.' + extension, 404);
        assert.match(missing.headers.get('content-type') ?? '', /^text\/html\b/, missing.url);
    }
}
const unknownRoute = await get('/v1/unknown.js', 404);
assert.match(unknownRoute.headers.get('content-type') ?? '', /^application\/json\b/);
assert.equal(unknownRoute.headers.get('cache-control'), 'no-store');
assert.equal(unknownRoute.headers.has('content-encoding'), false);
assert.equal((await unknownRoute.json()).code, 'route_not_found');
assert.match(unknownRoute.headers.get('x-request-id') ?? '', /^[0-9a-f-]{36}$/);
assert.equal(unknownRoute.headers.has('allow'), false);

for (const [method, resource, allow] of [
    ['GET', path, 'POST'],
    ['POST', availabilityPath, 'GET, HEAD'],
    ['DELETE', path + '/' + randomUUID(), 'GET, HEAD'],
    ['GET', path + '/' + randomUUID() + '/cancel', 'POST'],
    ['POST', '/doc', 'GET, HEAD'],
]) {
    const response = await fetch(base + resource, {method, headers});
    assert.equal(response.status, 405, resource);
    assert.equal(response.headers.get('allow'), allow, resource);
    assert.match(response.headers.get('content-type') ?? '', /^application\/json\b/, resource);
    assert.equal(response.headers.get('cache-control'), 'no-store', resource);
    assert.equal(typeof (await response.json()).error, 'string', resource);
}

for (const [resource, status, allow] of [
    ['/doc', 200, null],
    [availabilityPath + '?' + new URLSearchParams(slot), 200, null],
    ['/v1/unknown', 404, null],
    [path, 405, 'POST'],
]) {
    const response = await fetch(base + resource, {method: 'HEAD', headers});
    assert.equal(response.status, status, resource);
    assert.equal(response.headers.get('allow'), allow, resource);
    assert.equal(await response.text(), '', resource);
}

const specResponse = await get('/doc?json', 200);
assert.equal(specResponse.headers.has('content-encoding'), false);
assert.match(specResponse.headers.get('content-type') ?? '', /^application\/json\b/);
const specText = await specResponse.text();
assert.ok(specText.trimStart().startsWith('{'), specText.slice(0, 900));
const spec = JSON.parse(specText);
await checkOpenApi(base, spec);

async function expectInvalid(resource, options, message) {
    const response = await fetch(base + resource, options);
    assert.equal(response.status, 422, resource);
    assert.equal(response.headers.get('cache-control'), 'no-store');
    assert.deepEqual(await response.json(), {error: message, code: 'validation_failed'});
}

const validQuery = availabilityPath + '?' + new URLSearchParams(slot);
for (const run of [null, '', runId.replaceAll('-', '')]) {
    await expectInvalid(validQuery, {headers: run === null ? {} : {'X-Demo-Run': run}}, 'Нужен корректный UUID.');
}
const tables = await availability();
assert.deepEqual(await availability(slot, {'X-Demo-Run': runId.toUpperCase()}), tables);
await expectInvalid(availabilityPath + '?restaurantId[]=1', {headers}, 'Ожидается числовой идентификатор.');
for (const restaurantId of ['-1', '0', '1.5', '2147483648']) {
    await expectInvalid(availabilityPath + '?restaurantId=' + restaurantId, {headers},
        'Идентификатор должен быть положительным целым числом.');
}
assert.deepEqual(await availability({...slot, restaurantId: spec.components.schemas.Reserve.properties.restaurantId.maximum}), []);
for (const [start, message] of [
    ['2035-01-01T18:00:00.001Z', 'Укажите дату и время с секундами и часовым поясом.'],
    ['2035-01-01T18:00:00+14:01', 'Укажите дату и время с секундами и часовым поясом.'],
    ['2035-02-29T18:00:00Z', 'Некорректная дата или время.'],
    ['0000-01-01T18:00:00Z', 'Некорректная дата или время.'],
    ['2035-01-01T23:00:00+03:00', 'Конец интервала должен быть позже начала.'],
]) {
    const interval = {...slot, start};
    await expectInvalid(availabilityPath + '?' + new URLSearchParams(interval), {headers}, message);
    await expectInvalid(path, {method: 'POST', headers, body: JSON.stringify({...interval, tableId: 2, channel: 'app'})}, message);
}

assert.ok(tables.length > 0);
async function compete(tableId) {
    // Один UUID в разном регистре должен давать один ключ блокировки.
    const appHeaders = {...headers, 'X-Demo-Run': runId.toUpperCase()};
    const pair = await Promise.all([send('web', tableId), send('app', tableId, appHeaders)]);
    assert.deepEqual(pair.map(r => r.status).sort(), [201, 409]);
    const winner = await pair.find(r => r.status === 201).json();
    const item = base + path + '/' + winner.id.toUpperCase();
    assert.equal((await (await fetch(item, {headers})).json()).status, 'active');
    assert.deepEqual(await availability(), tables.filter(id => id !== tableId));
    const adjacent = {...slot, start: slot.end, end: '2035-01-01T22:00:00Z'};
    assert.deepEqual(await availability(adjacent), tables);
    const overlap = {...slot, start: '2035-01-01T22:59:59+03:00', end: '2035-01-02T00:00:00+03:00'};
    assert.deepEqual(await availability(overlap), tables.filter(id => id !== tableId));
    const cancellations = await Promise.all([cancel(item), cancel(item)]);
    assert.deepEqual(cancellations[0], cancellations[1]);
    assert.deepEqual(cancellations[0], {...winner, status: 'cancelled'});
    assert.deepEqual(await availability(), tables);
}

async function cancel(item) {
    const response = await fetch(item + '/cancel', {method: 'POST', headers});
    assert.equal(response.status, 200);
    const data = await response.json();
    assert.equal(data.status, 'cancelled');
    return data;
}

async function cancelAndRebook(tableId) {
    const first = await send('web', tableId);
    assert.equal(first.status, 201);
    const original = await first.json();
    const item = base + path + '/' + original.id;
    const [cancelled, attempt] = await Promise.all([cancel(item), send('app', tableId)]);
    assert.deepEqual(cancelled, {...original, status: 'cancelled'});

    // Вставка могла увидеть активную бронь до завершения отмены.
    let replacement = attempt;
    if (attempt.status === 409) {
        assert.deepEqual(await attempt.json(), {error: 'Стол уже занят на это время.', code: 'slot_unavailable'});
        assert.deepEqual(await availability(), tables);
        replacement = await send('app', tableId);
    }
    assert.equal(replacement.status, 201);
    const booked = await replacement.json();
    assert.notEqual(booked.id, original.id);
    assert.equal(booked.status, 'active');
    assert.equal(booked.channel, 'app');
    assert.deepEqual(await availability(), tables.filter(id => id !== tableId));
    const previous = await fetch(item, {headers});
    assert.equal(previous.status, 200);
    assert.deepEqual(await previous.json(), cancelled);
    await cancel(base + path + '/' + booked.id);
    assert.deepEqual(await availability(), tables);
}

async function replayConcurrently(tableId) {
    const key = randomUUID();
    const keyed = {...headers, 'Idempotency-Key': key};
    const pair = await Promise.all([
        send('web', tableId, keyed),
        send('web', tableId, {...keyed, 'Idempotency-Key': key.toUpperCase()}),
    ]);
    assert.deepEqual(pair.map(r => r.status), [201, 201]);
    const [first, second] = await Promise.all(pair.map(r => r.json()));
    assert.deepEqual(first, second);
    const cancelled = await cancel(base + path + '/' + first.id);
    const retry = await send('web', tableId, keyed);
    assert.equal(retry.status, 201);
    assert.deepEqual(await retry.json(), cancelled);
    assert.deepEqual(await availability(), tables);
}

async function raceRequests(firstTable, secondTable, sameKey) {
    const first = randomUUID();
    const second = sameKey ? first : randomUUID();
    const pair = await Promise.all([
        send('web', firstTable, {...headers, 'Idempotency-Key': first}),
        send('app', secondTable, {...headers, 'Idempotency-Key': second}),
    ]);
    const rejected = sameKey ? 422 : 409;
    assert.deepEqual(pair.map(r => r.status).sort(), [201, rejected]);
    const winner = await pair.find(r => r.status === 201).json();
    const failure = await pair.find(r => r.status === rejected).json();
    assert.deepEqual(failure, sameKey
        ? {error: 'Ключ уже использован для другой заявки.', code: 'idempotency_key_mismatch'}
        : {error: 'Стол уже занят на это время.', code: 'slot_unavailable'});
    await cancel(base + path + '/' + winner.id);
}

// Разные столы не конкурируют по EXCLUDE, их объединяет только ключ заявки.
assert.ok(tables.length >= 2);
for (let i = 0; i < 10; i++) {
    await replayConcurrently(tables[0]);
    await raceRequests(tables[0], tables[1], true);
    await raceRequests(tables[0], tables[0], false);
}
console.log('Idempotency OK: 10 rounds each of concurrent repeats, changed parameters and competing keys');

// Повторяем гонку после отмены. При взаимной блокировке одна из заявок получит 500.
const rounds = 10;
for (let round = 0; round < rounds; round++) {
    for (const tableId of tables) {
        await compete(tableId);
        await cancelAndRebook(tableId);
    }
}
console.log('HTTP OK: Nginx + PHP-FPM, ' + (portfolio ? 'portfolio, ' : '') + 'Swagger, input validation, gzip, headers, 404, 405 Allow, HEAD, ' + (rounds * tables.length) + ' rounds of competing bookings, double cancellation and concurrent rebooking.');
