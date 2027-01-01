<?php

declare(strict_types=1);

use App\Infrastructure\Payment\Outbox\OutboxSender;
use App\Infrastructure\Payment\Outbox\UnsentEvent;
use App\Payment\Command\RegisterPayment;
use App\Payment\Event\PaymentRegistered;
use App\Payment\Exception\EventNotPublished;
use App\Payment\Model\Payment\Payment;
use App\Payment\Outbox\Outbox;
use DI\Container;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

// Рядом работает настоящий events-outbox, поэтому тесты с подменённым издателем не показывают ему свои события.

/**
 * Старая дата ставит событие первым в очереди.
 */
function addOldEvent(Container $container): Uuid
{
    $event = testEvent();
    $id = Uuid::v7();
    service(Outbox::class, $container)->add(new PaymentRegistered($id, new Payment(
        eventId: $event->eventId,
        orderNumber: $event->orderNumber,
        amount: $event->amount,
        occurredAt: $event->occurredAt,
        createdAt: new DateTimeImmutable('2000-01-01T00:00:00Z'),
    )));

    return $id;
}

function sentAt(Uuid $id, Container $container): mixed
{
    return service(Connection::class, $container)->fetchOne('SELECT sent_at FROM outbox WHERE id = :id', ['id' => $id->toRfc4122()]);
}

it('marks the event only after it is published', function (): void {
    $published = [];
    $container = senderContainer(static function (UnsentEvent $event) use (&$published, &$container): void {
        assert($container instanceof Container);
        expect(sentAt($event->id, $container))->toBeNull();
        $published[] = $event;
    });
    $connection = service(Connection::class, $container);
    $connection->beginTransaction();
    try {
        $id = addOldEvent($container);
        expect(service(OutboxSender::class, $container)->sendNext())->toBeTrue();

        expect($published)->toHaveCount(1);
        $event = array_first($published);
        assert($event instanceof UnsentEvent);
        expect($event->id->equals($id))->toBeTrue();
        expect($event->type)->toBe('payment.registered');
        expect(json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR))->toMatchArray(['eventId' => $id->toRfc4122()]);
        expect(sentAt($id, $container))->not->toBeNull();
    } finally {
        $connection->rollBack();
    }
});

it('sends the same event again after a failure', function (): void {
    $attempts = [];
    $container = senderContainer(static function (UnsentEvent $event) use (&$attempts): void {
        $attempts[] = [$event->id->toRfc4122(), $event->payload];
        if (count($attempts) === 1) {
            throw new EventNotPublished('Broker is unavailable.');
        }
    });
    $connection = service(Connection::class, $container);
    $connection->beginTransaction();
    try {
        $id = addOldEvent($container);
        $sender = service(OutboxSender::class, $container);
        expect(static fn (): bool => $sender->sendNext())->toThrow(EventNotPublished::class);
        expect(sentAt($id, $container))->toBeNull();

        expect($sender->sendNext())->toBeTrue();
        expect($attempts)->toHaveCount(2);
        // Совпадают и идентификатор, и тело.
        expect(array_unique($attempts, SORT_REGULAR))->toHaveCount(1);
        expect(array_column($attempts, 0))->toBe([$id->toRfc4122(), $id->toRfc4122()]);
    } finally {
        $connection->rollBack();
    }
});

it('publishes the same event twice when the mark is not saved', function (): void {
    $published = [];
    $container = senderContainer(static function (UnsentEvent $event) use (&$published): void {
        $published[] = $event;
    });
    // Время нужно только для отметки, поэтому сбой происходит уже после публикации.
    $container->set(ClockInterface::class, new class () implements ClockInterface {
        private bool $failed = false;

        #[Override]
        public function now(): DateTimeImmutable
        {
            if (!$this->failed) {
                $this->failed = true;
                throw new RuntimeException('Process is interrupted.');
            }

            return new DateTimeImmutable();
        }
    });
    $connection = service(Connection::class, $container);
    $connection->beginTransaction();
    try {
        $id = addOldEvent($container);
        $sender = service(OutboxSender::class, $container);
        expect(static fn (): bool => $sender->sendNext())->toThrow(RuntimeException::class, 'Process is interrupted.');
        expect(sentAt($id, $container))->toBeNull();

        expect($sender->sendNext())->toBeTrue();
        expect(sentAt($id, $container))->not->toBeNull();
        expect($published)->toHaveCount(2);
        expect(array_unique($published, SORT_REGULAR))->toHaveCount(1);
        expect(array_first($published)?->id->toRfc4122())->toBe($id->toRfc4122());
    } finally {
        $connection->rollBack();
    }
});

it('gives different events to concurrent senders without waiting', function (): void {
    $published = [];
    $second = senderContainer(static function (UnsentEvent $event) use (&$published): void {
        $published[] = $event->id->toRfc4122();
    });
    $first = senderContainer(static function (UnsentEvent $event) use (&$published, $second): void {
        $published[] = $event->id->toRfc4122();
        // Первая строка ещё заблокирована. Без SKIP LOCKED второй издатель ждал бы её до lock_timeout.
        expect(service(OutboxSender::class, $second)->sendNext())->toBeTrue();
        expect(service(OutboxSender::class, $second)->sendNext())->toBeFalse();
    });

    // Второму соединению нужны зафиксированные строки. В отдельной схеме настоящий издатель их не увидит.
    $owner = service(Connection::class);
    $owner->executeStatement('DROP TABLE IF EXISTS tests.outbox');
    $owner->executeStatement('CREATE TABLE tests.outbox (LIKE public.outbox INCLUDING ALL)');
    try {
        foreach ([$first, $second] as $container) {
            service(Connection::class, $container)->executeStatement('SET search_path TO tests');
        }
        $ids = [addOldEvent($first)->toRfc4122(), addOldEvent($first)->toRfc4122()];

        expect(service(OutboxSender::class, $first)->sendNext())->toBeTrue();
        expect($published)->toBe($ids);
        expect($owner->fetchOne('SELECT count(*) FROM tests.outbox WHERE sent_at IS NULL'))->toBe(0);
    } finally {
        $owner->executeStatement('DROP TABLE tests.outbox');
    }
});

it('publishes the event of a registered payment to RabbitMQ', function (): void {
    $event = testEvent(guestId: Uuid::v7());
    service(RegisterPayment\Handler::class)->handle(new RegisterPayment\Command($event));

    $connection = service(Connection::class);
    $deadline = microtime(true) + 10;
    do {
        usleep(50_000);
        $sentAt = $connection->fetchOne("SELECT sent_at FROM outbox WHERE payload->>'paymentId' = :id", ['id' => $event->eventId->toRfc4122()]);
    } while ($sentAt === null && microtime(true) < $deadline);
    expect($sentAt)->toBeString();
});
