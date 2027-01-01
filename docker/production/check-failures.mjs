import assert from 'node:assert/strict';
import {spawn} from 'node:child_process';
import {once} from 'node:events';

// Ошибки 502 и 504, предел соединений и доверенный прокси. Внутри контейнера Nginx запускаются два временных процесса
// с копией его конфигурации: у первого приложения недоступны, у второго не отвечают. Рабочий процесс и сервисы не затрагиваются.
const container = process.env.PRODUCTION_NGINX ?? 'portfolio-production-nginx-1';
const uuid = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
const script = String.raw`
set -eu
dir=$(mktemp -d)
pids=
trap 'kill $pids 2>/dev/null || true; rm -r "$dir"' EXIT
prepare() { # имя, порт сайта, порт приложений, предел соединений
    mkdir -p "$dir/$1"
    cp /etc/nginx/conf.d/default.conf /etc/nginx/portfolio/*.inc "$dir/$1/"
    TRUSTED_PROXY=127.0.0.1 envsubst '$TRUSTED_PROXY' < /etc/nginx/templates/trusted-proxy.conf.template > "$dir/$1/trusted-proxy.conf"
    sed -i "s#/etc/nginx/portfolio/#$dir/$1/#; s#listen 80;#listen 127.0.0.1:$2;#; s#limit_conn connections_ip 100;#limit_conn connections_ip $4;#;
        s#http://search-nginx#http://127.0.0.1:$3#; s#http://events-nginx#http://127.0.0.1:$3#; s#php-fpm:9000#127.0.0.1:$3#; s#^    access_log .*#    access_log off;#; s#^error_log .*#error_log /dev/null;#; s#include fastcgi_params;#include /etc/nginx/fastcgi_params;#" "$dir/$1"/*
    printf 'pid %s;\nerror_log /dev/null;\nevents { }\nhttp { include /etc/nginx/mime.types; include %s/*.conf; }\n' "$dir/$1.pid" "$dir/$1" > "$dir/$1.main"
    nginx -t -q -c "$dir/$1.main"
    nginx -c "$dir/$1.main" -g 'daemon off;' &
    pids="$pids $!"
}
nc -lk -s 127.0.0.1 -p 18090 -e sleep 10 > /dev/null 2>&1 &
pids="$pids $!"
prepare down 18081 18099 100
prepare hang 18082 18090 3
# Ждём оба процесса. Отдельный адрес не расходует пределы проверяемых.
for port in 18081 18082; do
    curl -s -o /dev/null --retry 20 --retry-delay 1 --retry-connrefused --max-time 10 --interface 127.0.0.9 http://127.0.0.1:$port/robots.txt
done
ask() { # метка, адрес отправителя, X-Forwarded-For, URL, метод
    code=0
    : > "$dir/body.$1"; : > "$dir/head.$1"
    curl -s -o "$dir/body.$1" -D "$dir/head.$1" --max-time 20 --interface "$2" -H "X-Forwarded-For: $3" -H 'X-Request-Id: from-client' -X "$5" "$4" || code=$?
    { echo "### $1 $code"; tr -d '\r' < "$dir/head.$1"; cat "$dir/body.$1"; echo; } > "$dir/answer.$1"
}
down=http://127.0.0.1:18081
hang=http://127.0.0.1:18082
ask down-booking 127.0.0.1 192.0.2.1 $down/v1/reservations POST
ask down-search 127.0.0.1 192.0.2.1 "$down/v1/search?query=a" GET
ask down-events 127.0.0.1 192.0.2.1 $down/v1/runs/1 GET
ask down-docs 127.0.0.1 192.0.2.1 $down/doc GET
# Один запуск сверх шести на адрес. Сначала адреса от доверенного прокси, затем тот же заголовок от постороннего.
for i in 1 2 3 4 5 6 7; do ask same-$i 127.0.0.1 "198.51.100.$i, 192.0.2.7" $down/v1/runs POST; done
ask other 127.0.0.1 192.0.2.8 $down/v1/runs POST
for i in 1 2 3 4 5 6 7; do ask stranger-$i 127.0.0.2 "192.0.2.10$i" "$down/v1/tables/availability" GET; done
waiting=
for i in 1 2 3 4 5; do ask hang-$i 127.0.0.1 192.0.2.1 "$hang/v1/search?query=a" GET & waiting="$waiting $!"; done
ask hang-booking 127.0.0.1 192.0.2.2 $hang/v1/reservations POST & waiting="$waiting $!"
wait $waiting
# Посторонний с разными X-Forwarded-For расходует один предел: 21 запрос чтения проходит, дальше 429.
for i in $(seq 8 60); do ask stranger-$i 127.0.0.2 "192.0.2.1$i" "$down/v1/tables/availability" GET; done
# Ответы имеют смысл, только если временные процессы дожили до конца.
for pid in $pids; do kill -0 $pid; done
cat "$dir"/answer.*
`;
const shell = spawn('docker', ['exec', '-i', container, 'sh', '-s'], {stdio: ['pipe', 'pipe', 'inherit']});
const closed = once(shell, 'close');
// Если оболочка не запустилась, причину покажет код завершения, а не обрыв записи.
shell.stdin.on('error', () => {});
shell.stdin.end(script);
let output = '';
shell.stdout.setEncoding('utf8').on('data', chunk => { output += chunk; });
const [exitCode] = await closed;
assert.equal(exitCode, 0, 'Сценарий в контейнере завершился с кодом ' + exitCode);
const answers = new Map(output.split('### ').slice(1).map(block => {
    const [title, line, ...rest] = block.split('\n');
    const [name, error] = title.split(' ');
    assert.equal(error, '0', name + ': ошибка curl ' + error);
    const end = rest.indexOf('');
    const headers = rest.slice(0, end).map(header => [header.slice(0, header.indexOf(':')).toLowerCase(), header.slice(header.indexOf(':') + 1).trim()]);
    return [name, {status: Number(line.split(' ')[1]), headers, body: rest.slice(end + 1).join('\n')}];
}));
function assertError(name, status, code, retry) {
    const answer = answers.get(name);
    assert.ok(answer, name);
    assert.equal(answer.status, status, name);
    const names = answer.headers.map(([key]) => key);
    assert.equal(new Set(names).size, names.length, name + ': повторный заголовок');
    const header = Object.fromEntries(answer.headers);
    assert.equal(header['content-type'], 'application/json', name);
    assert.equal(header['cache-control'], 'no-store', name);
    assert.equal(header['retry-after'], retry, name);
    assert.equal(header['x-content-type-options'], 'nosniff', name);
    assert.equal(header['content-security-policy'], "default-src 'none'; frame-ancestors 'none'", name);
    assert.match(header['x-request-id'], uuid, name);
    assert.equal(JSON.parse(answer.body).code, code, name);
}
const named = prefix => [...answers.keys()].filter(name => new RegExp('^' + prefix + '-\\d+$').test(name));
const count = (names, status) => names.filter(name => answers.get(name).status === status).length;

for (const name of ['down-booking', 'down-search', 'down-events', 'down-docs']) assertError(name, 502, 'bad_gateway');
assertError('hang-booking', 504, 'gateway_timeout');
const hanging = named('hang');
assert.deepEqual([count(hanging, 504), count(hanging, 429)], [3, 2]);
for (const name of hanging) {
    if (answers.get(name).status === 504) assertError(name, 504, 'gateway_timeout');
    else assertError(name, 429, 'too_many_requests', '1');
}
console.log('Failures OK: 502, 504 and 429 for simultaneous connections, headers without duplicates.');

// Доверенный прокси передаёт адрес посетителя последним, начало списка посетитель может придумать сам.
assert.deepEqual([count(named('same'), 502), count(named('same'), 429)], [6, 1]);
assertError('same-7', 429, 'too_many_requests', '4');
assertError('other', 502, 'bad_gateway');
const strangers = named('stranger');
assert.equal(strangers.length, 60);
assert.ok(count(strangers, 502) >= 7 + 21, 'прошло ' + count(strangers, 502));
assert.ok(count(strangers, 429) > 0);
for (const name of strangers) {
    if (answers.get(name).status === 502) assertError(name, 502, 'bad_gateway');
    else assertError(name, 429, 'too_many_requests', '1');
}
console.log('Trusted proxy OK: limits by visitor address, forged X-Forwarded-For ignored.');
