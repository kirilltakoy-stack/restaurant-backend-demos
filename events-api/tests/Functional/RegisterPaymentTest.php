<?php

declare(strict_types=1);

use App\Payment\Command\RegisterPayment\Command;
use App\Payment\Command\RegisterPayment\Handler;
use App\Payment\Command\RegisterPayment\Outcome;
use App\Payment\Event\OrderPaid;
use App\Payment\Event\PaymentRegistered;
use App\Payment\Outbox\Outbox;
use App\Payment\Repository\PaymentRepository;
use DI\Container;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Assert;
use Symfony\Component\Uid\Uuid;

function register(OrderPaid $event, ?Container $container = null): Outcome
{
    return service(Handler::class, $container)->handle(new Command($event));
}

/** @return list<array{id: string, type: string, payload: string}> */
function outboxOf(OrderPaid $event): array
{
    /** @var list<array{id: string, type: string, payload: string}> $rows */
    $rows = service(Connection::class)->fetchAllAssociative(
        "SELECT id, type, payload FROM outbox WHERE payload->>'paymentId' = :id",
        ['id' => $event->eventId->toRfc4122()],
    );

    return $rows;
}

function countPayments(OrderPaid $event): mixed
{
    return service(Connection::class)->fetchOne('SELECT count(*) FROM payments WHERE event_id = :id', ['id' => $event->eventId->toRfc4122()]);
}

it('stores the payment together with its event', function (?Uuid $guestId): void {
    $event = testEvent(guestId: $guestId);
    expect(register($event))->toBe(Outcome::Recorded);

    expect(service(PaymentRepository::class)->get($event->eventId)->guestId?->toRfc4122())->toBe($guestId?->toRfc4122());
    $rows = outboxOf($event);
    expect($rows)->toHaveCount(1);
    $row = array_first($rows);
    Assert::assertNotNull($row);
    expect($row['type'])->toBe('payment.registered');
    // Событие получает собственный идентификатор, а оплату указывает отдельно.
    expect($row['id'])->not->toBe($event->eventId->toRfc4122());
    expect(json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR))->toEqual([
        'eventId' => $row['id'],
        'paymentId' => $event->eventId->toRfc4122(),
        'orderNumber' => 731,
        'amount' => 159_900,
        'currency' => 'RUB',
        'occurredAt' => '2030-01-01T18:30:00+00:00',
        ...($guestId instanceof Uuid ? ['guestId' => $guestId->toRfc4122()] : []),
    ]);
})->with(['with a guest' => [Uuid::v7()], 'without a guest' => [null]]);

it('adds no event for a duplicate or a conflict', function (): void {
    $event = testEvent(guestId: Uuid::v7());
    register($event);

    expect(register($event))->toBe(Outcome::Duplicate);
    expect(register(testEvent($event->eventId, guestId: Uuid::v7())))->toBe(Outcome::Conflict);
    expect(register(testEvent($event->eventId)))->toBe(Outcome::Conflict);
    expect(outboxOf($event))->toHaveCount(1);
});

it('does not store the payment when its event cannot be saved', function (): void {
    $container = eventsContainer();
    $container->set(Outbox::class, new class () implements Outbox {
        #[Override]
        public function add(PaymentRegistered $event): void
        {
            throw new RuntimeException('Outbox is unavailable.');
        }
    });
    $event = testEvent();

    expect(static fn (): Outcome => register($event, $container))->toThrow(RuntimeException::class);
    expect(countPayments($event))->toBe(0);
    // После отката то же событие можно зарегистрировать.
    expect(register($event))->toBe(Outcome::Recorded);
    expect(outboxOf($event))->toHaveCount(1);
});

it('creates one event when several processes register the same payment', function (): void {
    $event = testEvent();
    $id = $event->eventId->toRfc4122();
    $code = <<<'PHP'
        require 'vendor/autoload.php';
        require 'tests/Pest.php';
        $event = testEvent(Symfony\Component\Uid\Uuid::fromString($argv[1]));
        echo service(App\Payment\Command\RegisterPayment\Handler::class)->handle(new App\Payment\Command\RegisterPayment\Command($event))->name;
        PHP;

    // Незавершённая регистрация держит все процессы на первичном ключе, пока они не соберутся.
    $container = eventsContainer();
    $first = service(Connection::class, $container);
    $first->beginTransaction();
    $processes = [];
    try {
        register($event, $container);
        $environment = [...getenv(), 'PGAPPNAME' => $id, 'PGOPTIONS' => '-c lock_timeout=10s'];
        for ($i = 0; $i < 5; $i++) {
            $process = proc_open([PHP_BINARY, '-r', $code, $id], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $environment);
            Assert::assertIsResource($process);
            /** @var array{1: resource, 2: resource} $pipes */
            $processes[] = [$process, $pipes];
        }

        $observer = service(Connection::class);
        $deadline = microtime(true) + 8;
        do {
            usleep(20_000);
            $waiting = $observer->fetchOne("SELECT count(*) FROM pg_stat_activity WHERE application_name = :id AND wait_event_type = 'Lock'", ['id' => $id]);
        } while ($waiting !== 5 && microtime(true) < $deadline);
        Assert::assertSame(5, $waiting);
    } finally {
        // После отката запись достаётся ровно одному из ожидающих.
        $first->rollBack();
        $outcomes = [];
        foreach ($processes as [$process, $pipes]) {
            $outcomes[] = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            proc_close($process);
        }
    }

    sort($outcomes);
    expect($outcomes)->toBe(['Duplicate', 'Duplicate', 'Duplicate', 'Duplicate', 'Recorded']);
    expect(countPayments($event))->toBe(1);
    expect(outboxOf($event))->toHaveCount(1);
});
