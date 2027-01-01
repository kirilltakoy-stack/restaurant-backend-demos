<?php

declare(strict_types=1);

use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Status;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Assert;
use Symfony\Component\Uid\Uuid;

it('keeps the operation key unique even after cancellation', function (): void {
    $db = bookingConnection();
    $params = [Uuid::v4()->toRfc4122(), Uuid::v4()->toRfc4122()];
    $sql = <<<'SQL'
        INSERT INTO reservations (id, run_id, request_id, restaurant_id, table_id, starts_at, ends_at, created_at, status, channel)
        VALUES (gen_random_uuid(), ?, ?, 1, 1, now(), now() + interval '1 hour', now(), 'cancelled', 'web')
        SQL;
    $db->beginTransaction();
    try {
        $db->executeStatement($sql, $params);
        $db->executeStatement($sql, $params);
        Assert::fail('PostgreSQL accepted a duplicate operation key.');
    } catch (DriverException $error) {
        expect($error->getSQLState())->toBe('23505');
        expect($error->getMessage())->toContain('reservations_run_request_unique');
    } finally {
        $db->rollBack();
    }
});

it('rejects invalid reservation data in PostgreSQL', function (
    string $status,
    string $channel,
    int $minutes,
    string $constraint,
): void {
    $db = bookingConnection();

    // Обходим доменную валидацию и проверяем сами ограничения PostgreSQL.
    $db->beginTransaction();
    try {
        $db->executeStatement(<<<'SQL'
            INSERT INTO reservations (id, run_id, restaurant_id, table_id, starts_at, ends_at, created_at, status, channel)
            VALUES (gen_random_uuid(), gen_random_uuid(), 1, 1, now(), now() + make_interval(mins => ?), now(), ?, ?)
            SQL, [$minutes, $status, $channel]);
        Assert::fail('PostgreSQL accepted an invalid reservation.');
    } catch (DriverException $error) {
        expect($error->getSQLState())->toBe('23514');
        expect($error->getMessage())->toContain($constraint);
    } finally {
        $db->rollBack();
    }
})->with([
    'status' => ['unknown', 'web', 60, 'reservations_valid_status'],
    'channel' => ['active', 'unknown', 60, 'reservations_valid_channel'],
    'empty interval' => ['active', 'web', 0, 'reservations_valid_interval'],
]);

it('accepts every status and channel of the model', function (): void {
    $db = bookingConnection();
    $db->beginTransaction();
    try {
        foreach (Status::cases() as $status) {
            foreach (Channel::cases() as $channel) {
                // При новом значении enum нужно вручную обновить CHECK в миграции.
                expect($db->executeStatement(<<<'SQL'
                    INSERT INTO reservations (id, run_id, restaurant_id, table_id, starts_at, ends_at, created_at, status, channel)
                    VALUES (gen_random_uuid(), gen_random_uuid(), 1, 1, now(), now() + interval '1 hour', now(), ?, ?)
                    SQL, [$status->value, $channel->value]))->toBe(1);
            }
        }
    } finally {
        $db->rollBack();
    }
});

it('rejects overlapping active reservations written directly to PostgreSQL', function (): void {
    $db = bookingConnection();
    $run = Uuid::v4()->toRfc4122();
    $insert = static fn (string $status, string $start, string $end): int|string => $db->executeStatement(<<<'SQL'
        INSERT INTO reservations (id, run_id, restaurant_id, table_id, starts_at, ends_at, created_at, status, channel)
        VALUES (gen_random_uuid(), ?, 1, 1, ?, ?, now(), ?, 'web')
        SQL, [$run, $start, $end, $status]);

    $db->beginTransaction();
    try {
        $insert('active', '2035-01-01T18:00:00Z', '2035-01-01T20:00:00Z');
        $insert('active', '2035-01-01T20:00:00Z', '2035-01-01T22:00:00Z');
        $insert('cancelled', '2035-01-01T18:00:00Z', '2035-01-01T20:00:00Z');

        // Ошибку ждём только здесь: соседний интервал и отменённая бронь выше допустимы.
        try {
            $insert('active', '2035-01-01T19:59:59Z', '2035-01-01T21:00:00Z');
            Assert::fail('PostgreSQL accepted overlapping reservations.');
        } catch (DriverException $error) {
            expect($error->getSQLState())->toBe('23P01');
            expect($error->getMessage())->toContain('no_overlapping_reservations');
        }
    } finally {
        $db->rollBack();
    }
});
