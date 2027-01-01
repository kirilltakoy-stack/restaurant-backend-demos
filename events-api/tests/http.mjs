import assert from 'node:assert/strict';
import {randomUUID} from 'node:crypto';

// Проверяет путь через Nginx, PHP-FPM и настоящий обработчик очереди.
const base = process.env.EVENTS_BASE_URL;
const portfolio = Boolean(process.env.PORTFOLIO);
const docs = portfolio ? '/events/doc' : '/doc';
const page = await fetch(base + docs);
assert.equal(page.status, 200);
assert.match(await page.text(), /swagger-ui-bundle/);
const spec = await (await fetch(base + docs + '?json')).json();
assert.equal(spec.info.title, 'Events API');
assert.deepEqual(Object.keys(spec.paths).sort(), ['/health', '/v1/events', '/v1/runs', '/v1/runs/{id}']);
for (const internal of [spec.paths['/health'].get, spec.paths['/v1/events'].post]) assert.match(internal.description, /На общем сайте портфолио этот маршрут закрыт/);
// Ответ 503 с id запуска подходит под обе схемы, поэтому oneOf здесь был бы ошибкой.
assert.ok(spec.paths['/v1/runs'].post.responses[503].content['application/json'].schema.anyOf);
assert.equal((await fetch(base + '/health')).status, portfolio ? 404 : 200);

const post = (path, type, body) => fetch(base + path, {method: 'POST', headers: {'Content-Type': type}, body});
const started = await post('/v1/runs', 'application/json', '{"scenario":"failure_after_commit"}');
assert.equal(started.status, 202);
assert.equal(started.headers.get('cache-control'), 'no-store');
assert.ok(started.headers.get('x-request-id'));
const {id} = await started.json();

let history;
const deadline = Date.now() + 10_000;
do {
    await new Promise(resolve => setTimeout(resolve, 100));
    history = await (await fetch(base + '/v1/runs/' + id)).json();
} while (history.status === 'processing' && Date.now() < deadline);
assert.deepEqual(history.steps.map(({step, delivery, redelivered}) => [step, delivery, redelivered]), [
    ['published', 0, false],
    ['delivered', 1, false],
    ['committed', 1, false],
    ['connection_closed', 1, false],
    ['delivered', 2, true],
    ['duplicate', 2, true],
    ['ack_sent', 2, true],
]);
assert.equal(history.payments, 1);

const xml = `<OrderPaid><EventId>${randomUUID()}</EventId><OrderNumber>731</OrderNumber><Amount>159900</Amount><Currency>RUB</Currency><OccurredAt>2026-12-29T18:30:00Z</OccurredAt></OrderPaid>`;
assert.equal((await post('/v1/events', 'application/xml', xml)).status, portfolio ? 404 : 202);
assert.equal((await post('/v1/events', 'application/xml', '<!DOCTYPE OrderPaid>' + xml)).status, portfolio ? 404 : 422);
assert.equal((await fetch(base + '/v1/runs/1')).status, 422);
console.log('HTTP OK: docs, one payment with two deliveries, ' + (portfolio ? 'internal routes are closed.' : 'health, XML notification.'));
if (portfolio) await import('./portfolio.mjs');
