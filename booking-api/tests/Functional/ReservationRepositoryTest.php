<?php

declare(strict_types=1);

use App\Booking\Exception\BookingNotFound;
use App\Booking\Exception\SlotUnavailable;
use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Model\Reservation\Status;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Assert;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV4;
use Symfony\Component\Uid\UuidV7;

it('hydrates the saved reservation with its table and slot after clearing the identity map', function (): void {
    [$transaction, $repository, $em] = persistenceServices(bookingContainer());
    $reservation = testReservation(
        table: storedTable($em),
        slot: testSlot('2035-01-01T18:00:00+03:00', '2035-01-01T15:30:01Z'),
        channel: Channel::App,
        requestId: Uuid::v4(),
    );
    $transaction->run(static fn () => $repository->add($reservation));
    $em->clear();

    $runId = $reservation->runId;
    $id = $reservation->id;
    $loaded = $repository->get(runId: $runId, id: $id);
    expect($loaded)->not->toBe($reservation);
    expect($loaded->id)->toBeInstanceOf(UuidV7::class);
    expect($loaded->runId)->toBeInstanceOf(UuidV4::class);
    expect($loaded->id->equals($id))->toBeTrue();
    expect($loaded->runId->equals($runId))->toBeTrue();
    expect($loaded->requestId)->toEqual($reservation->requestId);
    expect($loaded->table->id()->equals($reservation->table->id()))->toBeTrue();
    expect($loaded->slot->equals($reservation->slot))->toBeTrue();
    expect($loaded->channel)->toBe(Channel::App);
    expect($loaded->status)->toBe(Status::Active);
    expect($loaded->createdAt)->toEqual($reservation->createdAt);
    expect($loaded->updatedAt)->toBeNull();
    expect(static fn (): Reservation => $repository->get(runId: Uuid::v4(), id: $id))->toThrow(BookingNotFound::class);

    $transaction->run(static fn () => $loaded->cancel($loaded->slot->start));
    $em->clear();
    $cancelled = $repository->get(runId: $runId, id: $id);
    expect($cancelled->status)->toBe(Status::Cancelled);
    expect($cancelled->createdAt)->toEqual($reservation->createdAt);
    expect($cancelled->updatedAt)->toEqual($reservation->slot->start);
});

it('does not update an unchanged table together with its reservation', function (): void {
    [$transaction, $repository, $em] = persistenceServices(bookingContainer());
    $reservation = testReservation(table: storedTable($em));
    $transaction->run(static fn () => $repository->add($reservation));
    $em->clear();

    $repository->get(runId: $reservation->runId, id: $reservation->id);
    $em->getUnitOfWork()->computeChangeSets();
    expect($em->getUnitOfWork()->getScheduledEntityUpdates())->toBe([]);
});

it('reads back reservations at the upper bound of the date range', function (): void {
    [$transaction, $repository, $em] = persistenceServices(bookingContainer());
    $reservation = testReservation(table: storedTable($em), slot: testSlot('9999-12-31T22:00:00Z', '9999-12-31T23:59:59Z'));
    $transaction->run(static fn () => $repository->add($reservation));
    $em->clear();

    $loaded = $repository->get(runId: $reservation->runId, id: $reservation->id);
    expect($loaded->slot->equals($reservation->slot))->toBeTrue();
});

it('translates only the overlap constraint and retains the original error', function (
    int $tableId,
    bool $reuseId,
    string $state,
    string $expected,
): void {
    [$transaction, $repository, $em] = persistenceServices(bookingContainer());
    $first = testReservation(table: storedTable($em, 1));
    $transaction->run(static fn () => $repository->add($first));
    $em->clear();

    // Для проверки первичного ключа берём другой стол, чтобы не нарушать EXCLUDE.
    $candidate = testReservation(
        id: $reuseId ? $first->id : null,
        runId: $first->runId,
        table: storedTable($em, $tableId),
        channel: Channel::App,
    );
    try {
        $transaction->run(static fn () => $repository->add($candidate));
        Assert::fail('Expected a database constraint violation.');
    } catch (Throwable $error) {
        expect($error::class)->toBe($expected);
        $driver = $error instanceof DriverException ? $error : $error->getPrevious();
        Assert::assertInstanceOf(DriverException::class, $driver);
        expect($driver->getSQLState())->toBe($state);
    }
    expect($em->getConnection()->isTransactionActive())->toBeFalse();
})->with([
    [1, false, '23P01', SlotUnavailable::class],
    [2, true, '23505', UniqueConstraintViolationException::class],
]);
