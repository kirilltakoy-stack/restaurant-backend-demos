<?php

declare(strict_types=1);

use PHPUnit\Framework\Assert;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Symfony\Component\Uid\Uuid;

/**
 * @param array<string, int|string>|string|null $payload
 * @return array{status: int, body: array<array-key, mixed>}
 */
function requestBooking(
    string $method,
    string $path,
    string $run,
    array|string|null $payload = null,
    string $type = 'application/json',
    ?ContainerInterface $container = null,
    ?string $requestId = null,
): array {
    $app = createHttpTestApp($container);
    $request = (new ServerRequestFactory())->createServerRequest($method, $path)
        ->withHeader('X-Demo-Run', $run);
    if ($requestId !== null) {
        $request = $request->withHeader('Idempotency-Key', $requestId);
    }
    if ($payload !== null) {
        $json = is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR);
        $request = $request->withHeader('Content-Type', $type)
            ->withBody((new StreamFactory())->createStream($json));
    }
    $response = $app->handle($request);
    $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    Assert::assertIsArray($body);

    return ['status' => $response->getStatusCode(), 'body' => $body];
}

/** @return array{restaurantId: int, tableId: int, channel: string, start: string, end: string} */
function bookingPayload(): array
{
    return [
        'restaurantId' => 1,
        'tableId' => 2,
        'channel' => 'web',
        'start' => '2035-01-01T18:00:00+03:00',
        'end' => '2035-01-01T20:00:00+03:00',
    ];
}

function createTestReservation(string $runId): string
{
    $response = requestBooking('POST', '/v1/reservations', $runId, bookingPayload());
    expect($response['status'])->toBe(201);
    $id = $response['body']['id'] ?? null;
    Assert::assertIsString($id);
    expect(Uuid::isValid($id))->toBeTrue();

    return $id;
}

it('detects partial, full and nested overlaps but permits neighbours', function (string $start, string $end, int $status): void {
    $runId = Uuid::v4()->toRfc4122();
    createTestReservation($runId);

    // Исходная бронь с 18:00 до 20:00 при +03:00 занимает [15:00, 17:00) в UTC.
    $data = ['start' => "2035-01-01T{$start}:00Z", 'end' => "2035-01-01T{$end}:00Z"] + bookingPayload();
    $response = requestBooking('POST', '/v1/reservations', $runId, $data);
    expect($response['status'])->toBe($status);
    if ($status === 409) {
        expect($response['body'])->toBe(['error' => 'Стол уже занят на это время.', 'code' => 'slot_unavailable']);
    }
})->with([
    'identical interval' => ['15:00', '17:00', 409],
    'overlap at start' => ['14:00', '16:00', 409],
    'overlap at end' => ['16:00', '18:00', 409],
    'nested interval' => ['15:30', '16:00', 409],
    'enclosing interval' => ['14:00', '19:00', 409],
    'adjacent before' => ['14:00', '15:00', 201],
    'adjacent after' => ['17:00', '18:00', 201],
]);

it('preserves the submitted offset on creation and returns the same instants in UTC after loading', function (): void {
    $runId = Uuid::v4()->toRfc4122();
    $path = '/v1/reservations';
    $payload = ['channel' => 'app'] + bookingPayload();
    $response = requestBooking('POST', $path, $runId, $payload);
    expect($response['status'])->toBe(201);
    $created = $response['body'];
    $id = $created['id'] ?? null;
    Assert::assertIsString($id);
    expect(Uuid::isValid($id))->toBeTrue();
    Assert::assertIsInt($created['restaurantId'] ?? null);
    Assert::assertIsInt($created['tableId'] ?? null);
    expect($created)->toEqual(['id' => $id, 'status' => 'active'] + $payload);

    $item = $path . '/' . $id;
    $stored = ['start' => '2035-01-01T15:00:00+00:00', 'end' => '2035-01-01T17:00:00+00:00'] + $created;
    expect(requestBooking('GET', $item, $runId))->toEqual(['status' => 200, 'body' => $stored]);
    $cancelled = ['status' => 'cancelled'] + $stored;
    expect(requestBooking('POST', $item . '/cancel', $runId))->toEqual(['status' => 200, 'body' => $cancelled]);
    expect(requestBooking('GET', $item, $runId))->toEqual(['status' => 200, 'body' => $cancelled]);
});

it('isolates reservations between demo runs', function (): void {
    $runId = Uuid::v4()->toRfc4122();
    $other = Uuid::v4()->toRfc4122();
    $item = '/v1/reservations/' . createTestReservation($runId);
    $missing = ['status' => 404, 'body' => ['error' => 'Бронирование не найдено.', 'code' => 'booking_not_found']];
    expect(requestBooking('GET', $item, $other))->toBe($missing);
    expect(requestBooking('POST', $item . '/cancel', $other))->toBe($missing);
    createTestReservation($other);

    $original = requestBooking('GET', $item, $runId);
    expect($original['status'])->toBe(200);
    expect($original['body']['status'] ?? null)->toBe('active');
});

it('allows simultaneous reservations at different tables', function (): void {
    $runId = Uuid::v4()->toRfc4122();
    createTestReservation($runId);
    $response = requestBooking('POST', '/v1/reservations', $runId, ['tableId' => 1] + bookingPayload());
    expect($response['status'])->toBe(201);
    expect($response['body']['tableId'] ?? null)->toBe(1);
});

it('cancels a reservation idempotently and releases the table', function (): void {
    $runId = Uuid::v4()->toRfc4122();
    $id = createTestReservation($runId);
    $path = '/v1/reservations/' . $id . '/cancel';
    $first = requestBooking('POST', $path, $runId);
    expect($first['status'])->toBe(200);
    expect($first['body']['status'] ?? null)->toBe('cancelled');
    expect(requestBooking('POST', $path, $runId))->toBe($first);
    expect(createTestReservation($runId))->not->toBe($id);
});

it('isolates table availability between demo runs and restores it after cancellation', function (): void {
    $runId = Uuid::v4()->toRfc4122();
    $other = Uuid::v4()->toRfc4122();
    $payload = bookingPayload();
    $query = http_build_query([
        'restaurantId' => $payload['restaurantId'],
        'start' => $payload['start'],
        'end' => $payload['end'],
    ]);
    $available = static function (string $run) use ($query): array {
        $response = requestBooking('GET', '/v1/tables/availability?' . $query, $run);
        expect($response['status'])->toBe(200);
        $ids = $response['body']['tableIds'] ?? null;
        Assert::assertIsList($ids);
        Assert::assertContainsOnlyInt($ids);

        return $ids;
    };

    $before = $available($runId);
    Assert::assertContains($payload['tableId'], $before);
    $id = createTestReservation($runId);
    $remaining = array_filter($before, static fn (mixed $tableId): bool => $tableId !== $payload['tableId']);
    expect($available($runId))->toBe(array_values($remaining));
    expect($available($other))->toBe($before);

    $cancel = requestBooking('POST', '/v1/reservations/' . $id . '/cancel', $runId);
    expect($cancel['status'])->toBe(200);
    expect($available($runId))->toBe($before);
});

it('distinguishes malformed reservation UUIDs from missing reservations', function (string $method, string $suffix): void {
    $runId = Uuid::v4()->toRfc4122();
    $missingId = Uuid::v4()->toRfc4122();

    expect(requestBooking($method, '/v1/reservations/invalid' . $suffix, $runId))
        ->toBe(['status' => 422, 'body' => ['error' => 'Нужен корректный UUID.', 'code' => 'validation_failed']]);
    expect(requestBooking($method, '/v1/reservations/' . $missingId . $suffix, $runId))
        ->toBe(['status' => 404, 'body' => ['error' => 'Бронирование не найдено.', 'code' => 'booking_not_found']]);
})->with([
    'view' => ['GET', ''],
    'cancel' => ['POST', '/cancel'],
]);

it('rejects an invalid demo run ID', function (): void {
    expect(requestBooking('POST', '/v1/reservations', 'bad', bookingPayload()))
        ->toBe(['status' => 422, 'body' => ['error' => 'Нужен корректный UUID.', 'code' => 'validation_failed']]);
});

it('rejects invalid reservation dates', function (string $start, string $message): void {
    $payload = ['start' => $start] + bookingPayload();
    expect(requestBooking('POST', '/v1/reservations', Uuid::v4()->toRfc4122(), $payload))
        ->toBe(['status' => 422, 'body' => ['error' => $message, 'code' => 'validation_failed']]);
})->with([
    'same instant across offsets' => ['2035-01-01T17:00:00Z', 'Конец интервала должен быть позже начала.'],
    'invalid calendar date' => ['2035-02-30T10:00:00Z', 'Некорректная дата или время.'],
    'UTC year out of range' => ['0001-01-01T00:00:00+00:01', 'Дата вне допустимого диапазона.'],
    'missing offset' => ['2035-01-01T09:00:00', 'Укажите дату и время с секундами и часовым поясом.'],
]);

it('refuses bookings that break the restaurant rules', function (string $start, string $end, string $message): void {
    $payload = ['start' => $start, 'end' => $end] + bookingPayload();
    expect(requestBooking('POST', '/v1/reservations', Uuid::v4()->toRfc4122(), $payload))
        ->toBe(['status' => 422, 'body' => ['error' => $message, 'code' => 'booking_not_allowed']]);
})->with([
    'past' => ['2020-01-01T18:00:00Z', '2020-01-01T20:00:00Z', 'Начало брони не может быть в прошлом, а длительность должна быть от 30 минут до 12 часов.'],
    'too short' => ['2035-01-01T18:00:00Z', '2035-01-01T18:29:59Z', 'Начало брони не может быть в прошлом, а длительность должна быть от 30 минут до 12 часов.'],
    'too long' => ['2035-01-01T18:00:00Z', '2035-01-02T06:00:01Z', 'Начало брони не может быть в прошлом, а длительность должна быть от 30 минут до 12 часов.'],
]);

it('refuses to cancel a finished visit but still shows it', function (): void {
    $runId = Uuid::v4()->toRfc4122();
    $item = '/v1/reservations/' . createTestReservation($runId);
    $container = bookingContainer();
    $container->set(ClockInterface::class, new class () implements ClockInterface {
        #[Override]
        public function now(): DateTimeImmutable
        {
            return new DateTimeImmutable('2035-01-01T17:00:00Z');
        }
    });
    expect(requestBooking('POST', $item . '/cancel', $runId, container: $container))->toBe([
        'status' => 409,
        'body' => ['error' => 'Визит уже завершён, отменить бронь нельзя.', 'code' => 'visit_finished'],
    ]);
    expect(requestBooking('GET', $item, $runId)['body']['status'] ?? null)->toBe('active');
});

it('rejects malformed JSON', function (): void {
    expect(requestBooking('POST', '/v1/reservations', Uuid::v4()->toRfc4122(), '{'))
        ->toBe(['status' => 400, 'body' => ['error' => '400 Bad Request', 'code' => 'bad_request']]);
});

it('rejects an unsupported content type', function (): void {
    expect(requestBooking('POST', '/v1/reservations', Uuid::v4()->toRfc4122(), '{}', 'text/plain'))
        ->toBe(['status' => 415, 'body' => ['error' => 'Требуется application/json.', 'code' => 'unsupported_media_type']]);
});

it('reports a missing table', function (): void {
    $payload = ['tableId' => 999] + bookingPayload();
    expect(requestBooking('POST', '/v1/reservations', Uuid::v4()->toRfc4122(), $payload))
        ->toBe(['status' => 404, 'body' => ['error' => 'Стол в этом ресторане не найден.', 'code' => 'table_not_found']]);
});

it('reports the first invalid reservation field', function (string $body, string $message): void {
    expect(requestBooking('POST', '/v1/reservations', Uuid::v4()->toRfc4122(), $body))
        ->toBe(['status' => 422, 'body' => ['error' => $message, 'code' => 'validation_failed']]);
})->with([
    'scalar JSON' => ['null', 'Передайте restaurantId и tableId как целые числа.'],
    'missing table' => ['{"restaurantId":1}', 'Передайте restaurantId и tableId как целые числа.'],
    'numeric string' => ['{"restaurantId":"1","tableId":2}', 'Передайте restaurantId и tableId как целые числа.'],
    'float' => ['{"restaurantId":1,"tableId":2.0}', 'Передайте restaurantId и tableId как целые числа.'],
    'boolean' => ['{"restaurantId":true,"tableId":2}', 'Передайте restaurantId и tableId как целые числа.'],
    'missing table before unknown channel' => ['{"restaurantId":1,"channel":"bot"}', 'Передайте restaurantId и tableId как целые числа.'],
    'unknown channel before non-string date' => ['{"restaurantId":1,"tableId":2,"channel":"bot","start":5}', 'Неизвестный канал бронирования.'],
    'non-string date' => ['{"restaurantId":1,"tableId":2,"channel":"web","start":5}', 'Укажите дату и время с секундами и часовым поясом.'],
    'missing channel' => ['{"restaurantId":1,"tableId":2}', 'Неизвестный канал бронирования.'],
    'array channel' => ['{"restaurantId":1,"tableId":2,"channel":[]}', 'Неизвестный канал бронирования.'],
    'unknown channel' => ['{"restaurantId":1,"tableId":2,"channel":"bot"}', 'Неизвестный канал бронирования.'],
    'zero' => ['{"restaurantId":0,"tableId":2,"channel":"web"}', 'Идентификатор должен быть положительным целым числом.'],
    'overflow' => ['{"restaurantId":1,"tableId":2147483648,"channel":"app"}', 'Идентификатор должен быть положительным целым числом.'],
    'table range before invalid date' => ['{"restaurantId":1,"tableId":-1,"channel":"app","start":"invalid"}', 'Идентификатор должен быть положительным целым числом.'],
    'valid maximum before missing dates' => ['{"restaurantId":2147483647,"tableId":2147483647,"channel":"web"}', 'Укажите дату и время с секундами и часовым поясом.'],
    'missing dates' => ['{"restaurantId":1,"tableId":2,"channel":"web"}', 'Укажите дату и время с секундами и часовым поясом.'],
    'invalid start before missing end' => ['{"restaurantId":1,"tableId":2,"channel":"web","start":"2035-02-29T18:00:00Z"}', 'Некорректная дата или время.'],
]);

it('preserves the first error when several fields are invalid', function (): void {
    $payload = ['restaurantId' => -1, 'channel' => 'unknown'] + bookingPayload();
    expect(requestBooking('POST', '/v1/reservations', '', $payload))
        ->toBe(['status' => 422, 'body' => ['error' => 'Неизвестный канал бронирования.', 'code' => 'validation_failed']]);
    expect(requestBooking('POST', '/v1/reservations', '', ['channel' => 'web'] + $payload))
        ->toBe(['status' => 422, 'body' => ['error' => 'Нужен корректный UUID.', 'code' => 'validation_failed']]);
});

it('reports a wrong date type before invalid values', function (string $run, array $fields): void {
    $payload = json_encode($fields + bookingPayload(), JSON_THROW_ON_ERROR);
    expect(requestBooking('POST', '/v1/reservations', $run, $payload))
        ->toBe(['status' => 422, 'body' => ['error' => 'Укажите дату и время с секундами и часовым поясом.', 'code' => 'validation_failed']]);
})->with([
    'run UUID' => ['invalid', ['start' => 5]],
    'table range' => ['a841b805-7844-44de-861a-feb6143de04d', ['tableId' => -1, 'start' => null]],
    'nonexistent start date' => ['a841b805-7844-44de-861a-feb6143de04d', ['start' => '2035-02-30T18:00:00Z', 'end' => null]],
]);

it('reports a wrong date type before the restaurant range in availability', function (): void {
    $query = http_build_query(['restaurantId' => 0, 'start' => ['abc'], 'end' => bookingPayload()['end']]);
    expect(requestBooking('GET', '/v1/tables/availability?' . $query, Uuid::v4()->toRfc4122()))
        ->toBe(['status' => 422, 'body' => ['error' => 'Укажите дату и время с секундами и часовым поясом.', 'code' => 'validation_failed']]);
});

it('replays the current reservation across offsets and never reactivates a cancelled one', function (): void {
    $run = Uuid::v4()->toRfc4122();
    $key = Uuid::v4()->toRfc4122();
    $path = '/v1/reservations';
    $payload = bookingPayload();
    $first = requestBooking('POST', $path, $run, $payload, requestId: $key);
    expect($first['status'])->toBe(201);
    $id = $first['body']['id'] ?? null;
    Assert::assertIsString($id);
    $item = $path . '/' . $id;

    $utc = ['start' => '2035-01-01T15:00:00Z', 'end' => '2035-01-01T17:00:00Z'] + $payload;
    $repeat = requestBooking('POST', $path, $run, $utc, requestId: strtoupper($key));
    expect($repeat['status'])->toBe(201);
    expect($repeat['body'])->toBe(requestBooking('GET', $item, $run)['body']);

    $other = requestBooking('POST', $path, Uuid::v4()->toRfc4122(), $payload, requestId: $key);
    expect($other['status'])->toBe(201);
    expect($other['body']['id'] ?? null)->not->toBe($id);

    $nextKey = Uuid::v4()->toRfc4122();
    expect(requestBooking('POST', $path, $run, $payload, requestId: $nextKey)['status'])->toBe(409);
    $cancelled = requestBooking('POST', $item . '/cancel', $run);
    expect($cancelled['body']['status'] ?? null)->toBe('cancelled');
    expect(requestBooking('POST', $path, $run, $payload, requestId: $key))->toBe(['status' => 201, 'body' => $cancelled['body']]);

    // У проигравшей заявки нет сохранённого результата. После отмены она может занять стол.
    $next = requestBooking('POST', $path, $run, $payload, requestId: $nextKey);
    expect($next['status'])->toBe(201);
    expect($next['body']['id'] ?? null)->not->toBe($id);
    expect(requestBooking('POST', $path, $run, $payload, requestId: $key))->toBe(['status' => 201, 'body' => $cancelled['body']]);
});

it('rejects a changed request under a successful key', function (string $field, int|string $value): void {
    $run = Uuid::v4()->toRfc4122();
    $key = Uuid::v4()->toRfc4122();
    $path = '/v1/reservations';
    $payload = bookingPayload();
    expect(requestBooking('POST', $path, $run, $payload, requestId: $key)['status'])->toBe(201);
    $payload[$field] = $value;
    expect(requestBooking('POST', $path, $run, $payload, requestId: $key))
        ->toBe(['status' => 422, 'body' => ['error' => 'Ключ уже использован для другой заявки.', 'code' => 'idempotency_key_mismatch']]);
})->with([
    'restaurant' => ['restaurantId', 2],
    'table' => ['tableId', 1],
    'channel' => ['channel', 'app'],
    'start' => ['start', '2035-01-01T15:00:01Z'],
    'end' => ['end', '2035-01-01T17:00:01Z'],
]);

it('rejects a present but invalid request key', function (string $key): void {
    expect(requestBooking('POST', '/v1/reservations', Uuid::v4()->toRfc4122(), bookingPayload(), requestId: $key))
        ->toBe(['status' => 422, 'body' => ['error' => 'Нужен корректный UUID.', 'code' => 'validation_failed']]);
})->with(['empty' => [''], 'malformed' => ['invalid']]);

it('does not bind a key to a missing table', function (): void {
    $run = Uuid::v4()->toRfc4122();
    $key = Uuid::v4()->toRfc4122();
    $path = '/v1/reservations';
    $missing = ['tableId' => 999] + bookingPayload();
    expect(requestBooking('POST', $path, $run, $missing, requestId: $key)['status'])->toBe(404);
    expect(requestBooking('POST', $path, $run, bookingPayload(), requestId: $key)['status'])->toBe(201);
});

it('rolls back a timed out reservation and allows a new request', function (
    string $timeout,
    string $state,
    ?string $blockedStep = null,
): void {
    $runId = Uuid::v4()->toRfc4122();
    $path = '/v1/reservations';
    $payload = bookingPayload();
    // Без указания шага проверяем прежний сценарий без ключа.
    $requestId = $blockedStep === null ? null : Uuid::v4()->toRfc4122();
    $key = $blockedStep === 'request'
        ? sprintf('reservation-request:%s:%s', $runId, $requestId)
        : reservationLockKey($runId, $payload['restaurantId'], $payload['tableId']);
    $holder = bookingConnection();
    $container = bookingContainer();
    $db = bookingConnection($container);

    // Второе соединение удерживает нужную блокировку до получения ответа.
    $db->executeQuery("SELECT set_config(:timeout, '100ms', false)", ['timeout' => $timeout]);
    $holder->beginTransaction();
    try {
        $holder->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(:key, 0))', ['key' => $key]);
        ['result' => $response, 'log' => $log] = captureErrorLog(
            static fn (): array => requestBooking('POST', $path, $runId, $payload, container: $container, requestId: $requestId),
        );
        expect($log)->toContain('SQLSTATE=' . $state);
        expect($response)->toBe(['status' => 503, 'body' => ['error' => 'Сервис временно не может выполнить запрос.', 'code' => 'service_unavailable']]);
        expect($db->isTransactionActive())->toBeFalse();
        expect($db->fetchOne('SELECT 1 FROM reservations WHERE run_id = ?', [$runId]))->toBeFalse();
    } finally {
        $holder->rollBack();
    }

    $created = requestBooking('POST', $path, $runId, $payload, requestId: $requestId);
    expect($created['status'])->toBe(201);
    if ($requestId !== null) {
        $repeat = requestBooking('POST', $path, $runId, $payload, requestId: $requestId);
        expect($repeat['status'])->toBe(201);
        expect($repeat['body']['id'] ?? null)->toBe($created['body']['id'] ?? false);
    }
    expect(requestBooking('POST', $path, $runId, $payload))
        ->toBe(['status' => 409, 'body' => ['error' => 'Стол уже занят на это время.', 'code' => 'slot_unavailable']]);
})->with([
    'lock timeout' => ['lock_timeout', '55P03'],
    'statement timeout' => ['statement_timeout', '57014'],
    'request lock timeout' => ['lock_timeout', '55P03', 'request'],
    'request statement timeout' => ['statement_timeout', '57014', 'request'],
    'table timeout after request lock' => ['lock_timeout', '55P03', 'table'],
]);
