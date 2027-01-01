<?php

declare(strict_types=1);

use App\Loyalty\Command\AccruePoints;
use App\Loyalty\Model\Accrual\Currency;
use App\Payment\Command\RegisterPayment;
use App\UI\Amqp\MessageCounter;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

// Сообщения обрабатывают настоящие контейнеры events-outbox и events-loyalty.

/** @return list<array{guest_id: string, points: int}> */
function accrualsOf(Uuid $paymentId): array
{
    /** @var list<array{guest_id: string, points: int}> $rows */
    $rows = service(Connection::class)->fetchAllAssociative(
        'SELECT guest_id, points FROM loyalty_accruals WHERE payment_id = :id',
        ['id' => $paymentId->toRfc4122()],
    );

    return $rows;
}

function loyaltyMessage(Uuid $paymentId, Uuid $guestId, int $amount = 159_900): string
{
    return json_encode([
        'paymentId' => $paymentId->toRfc4122(),
        'amount' => $amount,
        'currency' => 'RUB',
        'guestId' => $guestId->toRfc4122(),
    ], JSON_THROW_ON_ERROR);
}

it('accrues points for a registered payment', function (): void {
    $guestId = Uuid::v7();
    $event = testEvent(guestId: $guestId);
    service(RegisterPayment\Handler::class)->handle(new RegisterPayment\Command($event));

    $deadline = microtime(true) + 10;
    do {
        usleep(50_000);
        $accruals = accrualsOf($event->eventId);
    } while ($accruals === [] && microtime(true) < $deadline);
    expect($accruals)->toBe([['guest_id' => $guestId->toRfc4122(), 'points' => 15]]);
});

it('accrues points once for two publications and moves a conflict to the DLQ', function (): void {
    $paymentId = Uuid::v7();
    $guestId = Uuid::v7();
    $eventId = Uuid::v7()->toRfc4122();
    $body = loyaltyMessage($paymentId, $guestId);
    publishRaw($eventId, 'payments.events', 'payment.registered.test', $body);
    publishRaw($eventId, 'payments.events', 'payment.registered.test', $body);
    $conflictId = Uuid::v7()->toRfc4122();
    publishRaw($conflictId, 'payments.events', 'payment.registered.test', loyaltyMessage($paymentId, $guestId, 1));

    // Очередь одна, поэтому к отказу по третьему сообщению первые два уже обработаны.
    expect(awaitDeadLetter($conflictId, 'loyalty.test.dlq')->getBody())->toContain('"amount":1,');
    expect(accrualsOf($paymentId))->toBe([['guest_id' => $guestId->toRfc4122(), 'points' => 15]]);
});

it('moves a message that breaks the contract to the loyalty DLQ', function (): void {
    $id = Uuid::v7()->toRfc4122();
    publishRaw($id, 'payments.events', 'payment.registered.test', '{}');

    expect(MessageCounter::Acquired->read(awaitDeadLetter($id, 'loyalty.test.dlq')))->toBe(1);
});

it('moves the message to the loyalty DLQ after three failed attempts', function (): void {
    $paymentId = Uuid::v7();
    $guestId = Uuid::v7();
    $id = Uuid::v7()->toRfc4122();
    $container = eventsContainer();
    $blocker = service(Connection::class, $container);

    // Незавершённое начисление за ту же оплату держит обработчик, пока не сработает его lock_timeout.
    $blocker->beginTransaction();
    try {
        service(AccruePoints\Handler::class, $container)->handle(new AccruePoints\Command($paymentId, 159_900, Currency::Rub, $guestId));
        publishRaw($id, 'payments.events', 'payment.registered.test', loyaltyMessage($paymentId, $guestId));
        $message = awaitDeadLetter($id, 'loyalty.test.dlq');
    } finally {
        $blocker->rollBack();
    }

    expect(MessageCounter::Acquired->read($message))->toBe(3);
    expect(accrualsOf($paymentId))->toBe([]);
});
