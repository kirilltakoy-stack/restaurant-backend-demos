import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {randomUUID} from 'node:crypto';

// Проверяет удаление данных, пределы очередей и журналы. Запускается через make retention-check.
// Имя стенда не настраивается: скрипт удаляет данные и переполняет очереди, на других стендах ему не место.
const project = 'portfolio-retention-check';
const base = 'http://127.0.0.1:8772';
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
const name = service => project + '-' + service + '-1';
const docker = (args, input = '') => execFileSync('docker', args, {encoding: 'utf8', input, maxBuffer: 50_000_000, stdio: ['pipe', 'pipe', 'pipe']});
const stop = (...services) => docker(['stop', ...services.map(name)]);
const start = (...services) => docker(['start', ...services.map(name)]);
async function until(check, what, seconds = 60) {
    const deadline = Date.now() + seconds * 1000;
    while (!await check()) {
        assert.ok(Date.now() < deadline, 'Не дождались: ' + what);
        await wait(300);
    }
}

// --- Данные готовит администратор базы, удаляет только роль очистки.
const sql = (service, query) => docker(['exec', '-i', '-u', 'postgres', name(service + '-db'), 'psql', '-X', '-q', '-At', '-v', 'ON_ERROR_STOP=1', '-d', service], query).trim();
const clean = service => docker(['exec', '-i', '-e', 'PGOPTIONS=-c lock_timeout=2s', name(service + '-db'), 'sh', '-c',
    'PGPASSWORD=$(cat /run/secrets/' + (service === 'events' ? 'events_' : '') + 'cleaner_password) psql -X -q -v ON_ERROR_STOP=1 -h 127.0.0.1 -U ' + service + '_cleaner -d ' + service + ' -f /cleanup.sql 2>&1']).trim();
const ids = (table, column, list) => new Set(sql('events', 'SELECT ' + column + ' FROM ' + table + ' WHERE ' + column + " IN ('" + list.join("','") + "')").split('\n').filter(Boolean));

stop('events-outbox', 'events-consumer', 'events-loyalty', 'events-dead-letters');
sql('booking', 'TRUNCATE reservations');
sql('events', 'TRUNCATE demo_runs, payments, outbox, loyalty_accruals CASCADE');
docker(['exec', name('events-rabbitmq'), 'sh', '-c', 'for q in payments loyalty payments.dlq payments.demo.dlq loyalty.dlq; do rabbitmqctl -q purge_queue $q; done']);

// --- Booking: через сутки исчезают и активные, и отменённые брони, порция не ограничивает общий объём.
sql('booking', `
    INSERT INTO reservations (id, run_id, request_id, channel, status, starts_at, ends_at, restaurant_id, table_id, created_at)
    SELECT gen_random_uuid(), gen_random_uuid(), gen_random_uuid(), 'web', CASE WHEN n % 2 = 0 THEN 'active' ELSE 'cancelled' END,
        now() + interval '1 year', now() + interval '1 year 1 hour', 1, 1,
        now() - CASE WHEN n <= 2500 THEN interval '24 hours 1 minute' ELSE interval '23 hours 59 minutes' END
    FROM generate_series(1, 2510) n`);
assert.match(clean('booking'), /Deleted reservations: 2500/);
assert.equal(sql('booking', "SELECT count(*), count(*) FILTER (WHERE created_at < now() - interval '24 hours') FROM reservations"), '10|0');
assert.match(clean('booking'), /Deleted reservations: 0/);
console.log('Booking cleanup OK: 24 hours, several batches, repeated run.');

// --- Events: у каждого случая свой запуск.
const occurredAt = '2030-01-01T18:30:00+00:00';
function seed({age, acked = true, guest = false, accrued = false, sent = true, paid = true, run = true, secondAcked = null, step = 'ack_sent'}) {
    const [id, event, publication, second, guestId] = Array.from({length: 5}, () => randomUUID());
    const at = "now() - interval '" + age + "'";
    const queries = [];
    if (run) queries.push(
        `INSERT INTO demo_runs VALUES ('${id}', '${event}', 'normal', ${at})`,
        `INSERT INTO demo_publications (id, run_id, number, event, message_id) VALUES ('${publication}', '${id}', 1, 'order.paid', '${publication}')`,
        `INSERT INTO demo_steps (publication_id, step, delivery, redelivered, created_at) VALUES ('${publication}', '${acked ? step : 'published'}', 1, false, ${at})`,
        `INSERT INTO demo_failures VALUES ('${id}', ${at})`,
    );
    if (secondAcked !== null) queries.push(
        `INSERT INTO demo_publications (id, run_id, number, event, message_id) VALUES ('${second}', '${id}', 1, 'payment.registered', '${second}')`,
        `INSERT INTO demo_steps (publication_id, step, delivery, redelivered, created_at) VALUES ('${second}', '${secondAcked ? 'ack_sent' : 'published'}', 1, false, ${at})`,
    );
    if (paid) queries.push(
        `INSERT INTO payments (event_id, order_number, amount, currency, occurred_at, created_at, guest_id) VALUES ('${event}', 731, 159900, 'RUB', '${occurredAt}', ${at}, ${guest ? `'${guestId}'` : 'NULL'})`,
        `INSERT INTO outbox VALUES (gen_random_uuid(), 'payment.registered', jsonb_build_object('paymentId', '${event}'), ${at}, ${sent ? at : 'NULL'})`,
    );
    if (accrued) queries.push(`INSERT INTO loyalty_accruals VALUES ('${event}', '${guestId}', 159900, 'RUB', 1599, ${at})`);
    sql('events', queries.join(';\n'));
    return {id, event, paid, run, accrued};
}
const day = '24 hours 1 minute', week = '7 days 1 minute', recent = '23 hours 59 minutes';
const expired = {
    'завершён сутки назад': seed({age: day}),
    'баллы начислены': seed({age: day, guest: true, accrued: true, secondAcked: true}),
    'отказ прочитан из DLQ': seed({age: day, step: 'dead_lettered', paid: false}),
    'без ACK, неделя': seed({age: week, acked: false}),
    'публикация не подтверждена, неделя': seed({age: week, acked: false, paid: false}),
    'баллы не начислены, неделя': seed({age: week, guest: true}),
    'оплата без запуска, неделя': seed({age: week, run: false, guest: true, accrued: true}),
    'начисление без оплаты, неделя': seed({age: week, run: false, paid: false, accrued: true}),
};
const kept = {
    'завершён меньше суток назад': seed({age: recent}),
    'без ACK, сутки': seed({age: day, acked: false}),
    'публикация не подтверждена, сутки': seed({age: day, acked: false, paid: false}),
    'событие outbox без ACK, сутки': seed({age: day, guest: true, accrued: true, secondAcked: false}),
    'баллы не начислены, сутки': seed({age: day, guest: true}),
    'оплата без запуска, сутки': seed({age: day, run: false}),
};
const unsent = {
    'не отправлено, сутки': seed({age: day, sent: false}),
    'не отправлено, неделя': seed({age: week, sent: false}),
    'не отправлено, без запуска': seed({age: week, run: false, sent: false}),
};
function assertStored(cases, stored) {
    const all = Object.values(cases);
    const events = all.map(item => item.event);
    const found = {
        run: ids('demo_runs', 'id', all.map(item => item.id)), publication: ids('demo_publications', 'run_id', all.map(item => item.id)),
        failure: ids('demo_failures', 'run_id', all.map(item => item.id)), payment: ids('payments', 'event_id', events),
        outbox: ids('outbox', "payload->>'paymentId'", events), accrual: ids('loyalty_accruals', 'payment_id', events),
    };
    for (const [title, item] of Object.entries(cases)) assert.deepEqual({
        run: found.run.has(item.id), publication: found.publication.has(item.id), failure: found.failure.has(item.id),
        payment: found.payment.has(item.event), outbox: found.outbox.has(item.event), accrual: found.accrual.has(item.event),
    }, {
        run: stored && item.run, publication: stored && item.run, failure: stored && item.run,
        payment: stored && item.paid, outbox: stored && item.paid, accrual: stored && item.accrued,
    }, title);
}
assertStored({...expired, ...kept, ...unsent}, true);
// Порций несколько: к случаям выше добавлены 1200 завершённых запусков.
sql('events', `
    WITH runs AS (INSERT INTO demo_runs SELECT gen_random_uuid(), gen_random_uuid(), 'normal', now() - interval '2 days' FROM generate_series(1, 1200) RETURNING id),
    publications AS (INSERT INTO demo_publications (id, run_id, number, event, message_id) SELECT gen_random_uuid(), id, 1, 'order.paid', gen_random_uuid() FROM runs RETURNING id)
    SELECT count(*) FROM publications`);
sql('events', "INSERT INTO demo_steps (publication_id, step, delivery, redelivered, created_at) SELECT p.id, 'ack_sent', 1, false, now() FROM demo_publications p WHERE NOT EXISTS (SELECT FROM demo_steps s WHERE s.publication_id = p.id)");
assert.match(clean('events'), /Deleted runs: 1206, records without a run: 2\. Unsent events older than an hour: 3/);
assertStored(expired, false);
assertStored({...kept, ...unsent}, true);
assert.equal(sql('events', 'SELECT count(*) FROM demo_steps s WHERE NOT EXISTS (SELECT FROM demo_publications p WHERE p.id = s.publication_id)'), '0');
assert.match(clean('events'), /Deleted runs: 0, records without a run: 0\./);
// После отправки события запуск уже можно удалить.
sql('events', 'UPDATE outbox SET sent_at = now() WHERE sent_at IS NULL');
assert.match(clean('events'), /Deleted runs: 2, records without a run: 1\. Unsent events older than an hour: 0/);
assertStored(unsent, false);
console.log('Events cleanup OK: finished, unconfirmed, unsent, without a run, several batches, repeated run.');

// --- Права: роль очистки только удаляет, приложение удалять не может.
const rights = (service, role, table) => sql(service, `SELECT string_agg(p, ' ' ORDER BY p) FROM unnest(ARRAY['DELETE', 'INSERT', 'SELECT', 'TRUNCATE', 'UPDATE']) p WHERE has_table_privilege('${role}', '${table}', p)`);
assert.equal(rights('booking', 'booking_cleaner', 'reservations'), 'DELETE SELECT');
assert.equal(rights('booking', 'booking_cleaner', 'restaurant_tables'), '');
for (const table of ['demo_runs', 'payments', 'outbox', 'loyalty_accruals']) {
    assert.equal(rights('events', 'events_cleaner', table), 'DELETE SELECT', table);
    assert.ok(!rights('events', 'events_app', table).includes('DELETE'), table);
}
for (const table of ['demo_publications', 'demo_steps']) assert.equal(rights('events', 'events_cleaner', table), 'SELECT', table);
console.log('Cleaner privileges OK.');

// --- Очереди. Сообщения отправляет код приложения, каждое со своим подтверждением брокера.
// Счётчики отстают на несколько секунд, поэтому их ждём, а вывод о доставке делаем по базе.
const queues = () => Object.fromEntries(docker(['exec', name('events-rabbitmq'), 'rabbitmqctl', '-q', '--no-table-headers', 'list_queues', 'name', 'messages'])
    .trim().split('\n').map(line => line.split('\t')).map(([queue, count]) => [queue, Number(count)]));
function publish(count, {event = null, broken = false, guest = true} = {}) {
    return JSON.parse(docker(['exec', '-i', name('events-fpm'), 'php'], `<?php
        require '/app/vendor/autoload.php';
        use App\\Infrastructure\\RabbitMq\\{MessagePublisher, OrderPaidJson, RoutingKey};
        use App\\Payment\\Event\\OrderPaid;
        use App\\Payment\\Exception\\EventNotPublished;
        use App\\Payment\\Model\\Payment\\ValueObject\\{Currency, Money, OrderNumber};
        use Symfony\\Component\\Uid\\Uuid;
        $container = require '/app/config/container.php';
        $publisher = $container->get(MessagePublisher::class);
        $accepted = []; $rejected = 0;
        for ($i = 0; $i < ${count}; $i++) {
            $id = ${event ? `Uuid::fromString('${event}')` : 'Uuid::v7()'};
            $event = new OrderPaid($id, new OrderNumber(731), new Money(159900, Currency::Rub), new DateTimeImmutable('${occurredAt}'), ${guest ? 'Uuid::v7()' : 'null'});
            try {
                $publisher->publish(${broken ? "'{}'" : '(new OrderPaidJson())->encode($event)'}, Uuid::v7(), RoutingKey::OrderPaid);
                $accepted[] = $id->toRfc4122();
            } catch (EventNotPublished) { $rejected++; }
        }
        echo json_encode(['accepted' => $accepted, 'rejected' => $rejected]);`));
}

// Поздняя доставка: запуск без ACK пережил очистку, поэтому оплата второй раз не записывается.
const late = kept['без ACK, сутки'];
start('events-consumer');
publish(1, {event: late.event, guest: false});
// Очередь читается по порядку: если записана следующая оплата, поздняя уже обработана.
const next = publish(1);
await until(() => ids('payments', 'event_id', next.accepted).size === 1, 'обработка поздней доставки');
assert.equal(sql('events', "SELECT count(*), (SELECT count(*) FROM outbox WHERE payload->>'paymentId' = '" + late.event + "') FROM payments WHERE event_id = '" + late.event + "'"), '1|1');
console.log('Late delivery OK: the payment kept by the cleanup rejects the duplicate.');

// Рабочая очередь: сверх предела брокер отказывает, принятые сообщения не теряются.
stop('events-consumer');
const batch = publish(1005);
// Кворумная очередь может превысить предел на несколько сообщений.
assert.ok(batch.accepted.length >= 1000 && batch.accepted.length < 1005, 'Принято ' + batch.accepted.length);
await until(() => queues().payments === batch.accepted.length, 'все принятые сообщения в очереди');
const refused = await fetch(base + '/v1/runs', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: '{"scenario":"normal"}'});
assert.deepEqual([refused.status, (await refused.json()).code], [503, 'event_not_confirmed']);
start('events-consumer');
await until(() => queues().payments === 0, 'разбор очереди payments');
const more = publish(10);
assert.deepEqual([more.accepted.length, more.rejected], [10, 0]);
const accepted = [...batch.accepted, ...more.accepted];
await until(() => ids('payments', 'event_id', accepted).size === accepted.length, 'запись всех принятых оплат');
console.log('Queue payments OK: limit ' + batch.accepted.length + ', publisher is refused, accepted events are registered.');

// Очередь loyalty полна: событие остаётся в outbox и уходит после освобождения места.
start('events-outbox');
const unsentCount = () => Number(sql('events', 'SELECT count(*) FROM outbox WHERE sent_at IS NULL'));
await until(() => queues().loyalty >= 1000, 'заполнение очереди loyalty', 120);
await wait(3000);
assert.ok(queues().loyalty < 1005, 'loyalty: ' + queues().loyalty);
assert.ok(unsentCount() > 0);
const waiting = unsentCount();
start('events-loyalty');
await until(() => unsentCount() === 0 && queues().loyalty === 0, 'отправка оставшихся событий');
await until(() => ids('loyalty_accruals', 'payment_id', accepted).size === accepted.length, 'все начисления');
assert.deepEqual([queues()['payments.dlq'], queues()['loyalty.dlq']], [0, 0]);
console.log('Queue loyalty OK: ' + waiting + ' events waited in the outbox, every payment has one accrual.');

// DLQ: сверх предела вытесняются самые старые отказы, рабочая очередь не останавливается.
const broken = publish(1020, {broken: true});
assert.equal(broken.accepted.length, 1020);
const after = publish(1);
await until(() => ids('payments', 'event_id', after.accepted).size === 1, 'оплата после переполнения DLQ');
await until(() => queues()['payments.dlq'] >= 1000, 'заполнение DLQ');
await wait(6000);
assert.ok(queues()['payments.dlq'] >= 1000 && queues()['payments.dlq'] < 1005, 'payments.dlq: ' + queues()['payments.dlq']);
const policies = docker(['exec', name('events-rabbitmq'), 'rabbitmqctl', '-q', '--no-table-headers', 'list_queues', 'name', 'effective_policy_definition']);
for (const queue of ['payments.dlq', 'payments.demo.dlq', 'loyalty.dlq']) {
    const line = policies.split('\n').find(text => text.startsWith(queue + '\t'));
    assert.match(line, /max-length.*1000/, queue);
    assert.match(line, /message-ttl.*604800000/, queue);
}
// Семь дней не ждём: временная политика сокращает срок. Он назначается при поступлении в очередь, прежних сообщений не касается.
docker(['exec', name('events-rabbitmq'), 'rabbitmqctl', '-q', 'purge_queue', 'payments.dlq']);
docker(['exec', name('events-rabbitmq'), 'rabbitmqctl', '-q', 'set_policy', '--priority', '1', '--apply-to', 'quorum_queues', 'short-ttl', '^payments\\.dlq$', '{"message-ttl":15000,"max-length":1000}']);
try {
    await until(() => queues()['payments.dlq'] === 0, 'пустая DLQ');
    publish(1, {broken: true});
    await until(() => queues()['payments.dlq'] === 1, 'отказ в DLQ', 14);
    await until(() => queues()['payments.dlq'] === 0, 'удаление просроченного отказа');
} finally {
    docker(['exec', name('events-rabbitmq'), 'rabbitmqctl', '-q', 'clear_policy', 'short-ttl']);
}
console.log('Dead letters OK: oldest are dropped over the limit, the working queue keeps moving, expiration works.');

// --- Журналы публичного Nginx.
const nginx = script => docker(['exec', name('nginx'), 'sh', '-c', script]).trim();
nginx('rm -f /var/log/portfolio/*.*.log');
nginx('cd /var/log/portfolio && echo old > access.20000101-000000.log && touch -d "@$(($(date +%s) - 8660 * 60))" access.20000101-000000.log'
    + ' && echo kept > access.20000102-000000.log && touch -d "@$(($(date +%s) - 8500 * 60))" access.20000102-000000.log'
    + ' && head -c 11000000 /dev/zero | tr "\\0" "x" >> access.log');
await fetch(base + '/v1/search?query=retention', {headers: {'X-Forwarded-For': '192.0.2.77'}});
await until(() => nginx('ls /var/log/portfolio').split('\n').some(file => /^access\.20[1-9]/.test(file)), 'ротация журнала', 90);
const files = nginx('ls /var/log/portfolio').split('\n');
assert.ok(!files.includes('access.20000101-000000.log') && files.includes('access.20000102-000000.log'), String(files));
const probe = (await fetch(base + '/v1/unknown')).headers.get('x-request-id');
await until(() => nginx('cat /var/log/portfolio/access.log').includes(probe), 'запись в новый файл', 5);
assert.ok(Number(nginx('wc -c < /var/log/portfolio/access.log')) < 1_000_000);
// Адреса не попадают в журналы без ограничения срока.
assert.ok(!docker(['logs', name('nginx')]).includes('/v1/'));
assert.ok(!docker(['logs', name('search-nginx')]).includes('192.0.2.77'));
console.log('Access logs OK: age, size, reopening, no visitor addresses in container logs.');
