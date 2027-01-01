<?php

declare(strict_types=1);

use App\Booking\Command\Cancel;
use App\Booking\Command\Reserve;
use App\Booking\Exception\BookingNotAllowed;
use App\Booking\Exception\BookingNotFound;
use App\Booking\Exception\RequestMismatch;
use App\Booking\Exception\VisitFinished;
use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Model\Reservation\Status;
use App\Booking\Model\Table\Table;
use App\Booking\Model\Table\ValueObject\TableId;
use App\Booking\Query\ViewReservationQuery;
use App\Booking\Repository\ReservationRepository;
use App\Booking\Repository\TableRepository;
use App\Booking\Specification\BookableSlotSpecification;
use App\Booking\Transaction\ReservationLock;
use App\Shared\Transaction\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Порты сценариев в памяти. Журнал фиксирует порядок обращений.
 */
final class InMemoryBooking implements ClockInterface, ReservationLock, ReservationRepository, Transaction
{
    /** @var list<string> */
    public array $log = [];

    /** @param list<Reservation> $reservations */
    public function __construct(public array $reservations = [], private readonly string $now = '2030-01-01T00:00:00Z')
    {
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable($this->now);
    }

    #[Override]
    public function run(callable $operation): mixed
    {
        $this->log[] = 'begin';
        $result = $operation();
        $this->log[] = 'commit';

        return $result;
    }

    #[Override]
    public function lockRequest(Uuid $runId, Uuid $requestId): void
    {
        $this->log[] = 'lock request';
    }

    #[Override]
    public function lockTable(Uuid $runId, TableId $tableId): void
    {
        $this->log[] = 'lock table';
    }

    #[Override]
    public function add(Reservation $reservation): void
    {
        $this->log[] = 'add';
        $this->reservations[] = $reservation;
    }

    #[Override]
    public function findByRequest(Uuid $runId, Uuid $requestId): ?Reservation
    {
        $this->log[] = 'find request';

        return array_find(
            $this->reservations,
            static fn (Reservation $item): bool => $item->runId->equals($runId) && $requestId->equals($item->requestId),
        );
    }

    #[Override]
    public function get(Uuid $runId, Uuid $id): Reservation
    {
        return array_find(
            $this->reservations,
            static fn (Reservation $item): bool => $item->runId->equals($runId) && $item->id->equals($id),
        ) ?? throw new BookingNotFound();
    }

    #[Override]
    public function getForUpdate(Uuid $runId, Uuid $id): Reservation
    {
        return $this->get($runId, $id);
    }

    public function reserve(Reserve\Command $command): Reservation
    {
        return (new Reserve\Handler($this, $this, $this, new InMemoryTables($this), new BookableSlotSpecification($this), $this))->handle($command);
    }

    public function cancel(Cancel\Command $command): Reservation
    {
        return (new Cancel\Handler($this, $this, $this))->handle($command);
    }
}

/**
 * Находит любой стол и пишет обращение в общий журнал.
 */
final readonly class InMemoryTables implements TableRepository
{
    public function __construct(private InMemoryBooking $booking)
    {
    }

    #[Override]
    public function get(TableId $id): Table
    {
        $this->booking->log[] = 'get table';

        return new Table($id);
    }
}

function reserveCommand(?Uuid $runId = null, ?Uuid $requestId = null, Channel $channel = Channel::Web): Reserve\Command
{
    return new Reserve\Command($runId ?? Uuid::v4(), new TableId(1, 2), testSlot(), $channel, $requestId);
}

it('locks the request before the table and adds the reservation in one transaction', function (): void {
    $booking = new InMemoryBooking();
    $reservation = $booking->reserve(reserveCommand(requestId: Uuid::v4()));
    expect($booking->reservations)->toBe([$reservation]);
    expect($reservation->createdAt)->toEqual($booking->now());
    expect($booking->log)->toBe(['begin', 'lock request', 'find request', 'get table', 'lock table', 'add', 'commit']);
});

it('skips the request lock without a key', function (): void {
    $booking = new InMemoryBooking();
    $reservation = $booking->reserve(reserveCommand());
    expect($booking->reservations)->toBe([$reservation]);
    expect($booking->log)->toBe(['begin', 'get table', 'lock table', 'add', 'commit']);
});

it('replays a saved request even when its slot is already in the past', function (): void {
    $saved = testReservation(requestId: Uuid::v4());
    $booking = new InMemoryBooking([$saved], '2040-01-01T00:00:00Z');
    expect($booking->reserve(reserveCommand($saved->runId, $saved->requestId)))->toBe($saved);
    expect($booking->reservations)->toBe([$saved]);
    expect($booking->log)->toBe(['begin', 'lock request', 'find request', 'commit']);
});

it('rejects a changed request without touching the table', function (): void {
    $saved = testReservation(requestId: Uuid::v4());
    $booking = new InMemoryBooking([$saved]);
    expect(static fn (): Reservation => $booking->reserve(reserveCommand($saved->runId, $saved->requestId, Channel::App)))
        ->toThrow(RequestMismatch::class);
    expect($booking->log)->toBe(['begin', 'lock request', 'find request']);
});

it('refuses a new booking in the past before locking the table', function (): void {
    $booking = new InMemoryBooking(now: '2040-01-01T00:00:00Z');
    expect(static fn (): Reservation => $booking->reserve(reserveCommand()))->toThrow(BookingNotAllowed::class);
    expect($booking->log)->toBe(['begin']);
});

it('views a reservation within its demo run without a transaction', function (): void {
    $saved = testReservation();
    $booking = new InMemoryBooking([$saved]);
    $query = new ViewReservationQuery($booking);
    expect($query->execute($saved->runId, $saved->id))->toBe($saved);
    expect(static fn (): Reservation => $query->execute(Uuid::v4(), $saved->id))->toThrow(BookingNotFound::class);
    expect($booking->log)->toBe([]);
});

it('cancels a reservation within its demo run', function (): void {
    $saved = testReservation();
    $booking = new InMemoryBooking([$saved]);
    expect(static fn (): Reservation => $booking->cancel(new Cancel\Command(Uuid::v4(), $saved->id)))->toThrow(BookingNotFound::class);
    expect($booking->cancel(new Cancel\Command($saved->runId, $saved->id)))->toBe($saved);
    expect($saved->status)->toBe(Status::Cancelled);
});

it('uses the clock to refuse cancelling a finished visit', function (): void {
    $saved = testReservation();
    $booking = new InMemoryBooking([$saved], '2035-01-01T20:00:00Z');
    expect(static fn (): Reservation => $booking->cancel(new Cancel\Command($saved->runId, $saved->id)))->toThrow(VisitFinished::class);
    expect($saved->status)->toBe(Status::Active);
});
