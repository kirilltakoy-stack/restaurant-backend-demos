<?php

declare(strict_types=1);

use App\Booking\Command\Cancel;
use App\Booking\Command\Reserve;
use App\Booking\Exception\BookingNotFound;
use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Model\Table\ValueObject\TableId;
use App\Booking\Repository\ReservationRepository;
use App\Booking\Repository\TableRepository;
use App\Booking\Specification\BookableSlotSpecification;
use App\Booking\Transaction\ReservationLock;
use App\Shared\Transaction\Transaction;
use League\Tactician\CommandBus;
use League\Tactician\Exception\MissingHandlerException;
use PHPUnit\Framework\Assert;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

/** @param list<class-string> $created */
function trackedCommandBus(array &$created): CommandBus
{
    $container = bookingContainer();
    // Фабрики отмечают создание обработчиков, сохраняя реальные зависимости и вызов handle().
    $container->set(Reserve\Handler::class, static function (
        Transaction $transaction,
        ReservationLock $lock,
        ReservationRepository $reservationRepository,
        TableRepository $tableRepository,
        BookableSlotSpecification $bookableSlot,
        ClockInterface $clock,
    ) use (&$created): Reserve\Handler {
        $created[] = Reserve\Handler::class;

        return new Reserve\Handler($transaction, $lock, $reservationRepository, $tableRepository, $bookableSlot, $clock);
    });
    $container->set(Cancel\Handler::class, static function (
        Transaction $transaction,
        ReservationRepository $reservationRepository,
        ClockInterface $clock,
    ) use (&$created): Cancel\Handler {
        $created[] = Cancel\Handler::class;

        return new Cancel\Handler($transaction, $reservationRepository, $clock);
    });

    $bus = $container->get(CommandBus::class);
    Assert::assertInstanceOf(CommandBus::class, $bus);
    expect($created)->toBe([]);

    return $bus;
}

it('loads only the reserve handler and returns the reservation', function (): void {
    $created = [];
    $bus = trackedCommandBus($created);
    $run = Uuid::v4();
    $reservation = $bus->handle(new Reserve\Command($run, new TableId(1, 1), testSlot(), Channel::Web));

    Assert::assertInstanceOf(Reservation::class, $reservation);
    expect($reservation->runId)->toBe($run);
    expect($reservation->id)->toBeInstanceOf(UuidV7::class);
    expect($created)->toBe([Reserve\Handler::class]);
});

it('loads only the cancel handler and propagates its exception', function (): void {
    $created = [];
    $bus = trackedCommandBus($created);
    $command = new Cancel\Command(runId: Uuid::v4(), id: Uuid::v4());

    expect(static fn (): mixed => $bus->handle($command))->toThrow(BookingNotFound::class);
    expect($created)->toBe([Cancel\Handler::class]);
});

it('rejects unknown commands without loading a handler', function (): void {
    $created = [];
    $bus = trackedCommandBus($created);

    expect(static fn (): mixed => $bus->handle(new stdClass()))->toThrow(MissingHandlerException::class);
    expect($created)->toBe([]);
});
