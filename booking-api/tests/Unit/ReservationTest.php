<?php

declare(strict_types=1);

use App\Booking\Exception\InvalidId;
use App\Booking\Exception\InvalidTimeSlot;
use App\Booking\Exception\VisitFinished;
use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Status;
use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\ValueObject\TableId;

it('rejects empty and backwards intervals across offsets', function (string $end): void {
    new TimeSlot(new DateTimeImmutable('2035-01-01T18:00:00+03:00'), new DateTimeImmutable($end));
})->with(['2035-01-01T15:00:00Z', '2035-01-01T14:59:59Z'])->throws(InvalidTimeSlot::class);

it('starts active and permits repeated cancellation even after the visit', function (): void {
    $reservation = testReservation();
    expect($reservation->status)->toBe(Status::Active);
    expect($reservation->updatedAt)->toBeNull();
    $reservation->cancel($reservation->slot->start);
    $reservation->cancel($reservation->slot->end);
    expect($reservation->status)->toBe(Status::Cancelled);
    // Повторная отмена ничего не меняет, поэтому время остаётся от первой.
    expect($reservation->updatedAt)->toBe($reservation->slot->start);
});

it('permits cancellation until the last second of the visit', function (): void {
    $reservation = testReservation();
    $reservation->cancel($reservation->slot->end->modify('-1 second'));
    expect($reservation->status)->toBe(Status::Cancelled);
});

it('refuses to cancel a finished visit', function (): void {
    $reservation = testReservation();
    expect(static fn () => $reservation->cancel($reservation->slot->end))->toThrow(VisitFinished::class);
    expect($reservation->status)->toBe(Status::Active);
    expect($reservation->updatedAt)->toBeNull();
});

it('matches a repeated request by instants, table and channel', function (): void {
    $reservation = testReservation();
    $tableId = new TableId(1, 2);
    $sameInstants = testSlot('2035-01-01T21:00:00+03:00', '2035-01-01T23:00:00+03:00');
    expect($reservation->matches($tableId, $sameInstants, Channel::Web))->toBeTrue();
    expect($reservation->matches(new TableId(1, 1), $sameInstants, Channel::Web))->toBeFalse();
    expect($reservation->matches(new TableId(2, 2), $sameInstants, Channel::Web))->toBeFalse();
    expect($reservation->matches($tableId, testSlot(end: '2035-01-01T20:00:01Z'), Channel::Web))->toBeFalse();
    expect($reservation->matches($tableId, $sameInstants, Channel::App))->toBeFalse();
});

it('rejects dates that shift outside the readable UTC range', function (string $start, string $end): void {
    testSlot($start, $end);
})->with([
    ['0001-01-01T00:00:00+00:01', '0001-01-01T02:00:00Z'],
    ['9999-12-31T22:00:00Z', '9999-12-31T23:59:59-00:01'],
])->throws(InvalidTimeSlot::class);

it('accepts both ends of the readable UTC range', function (): void {
    $slot = testSlot('0001-01-01T00:00:00Z', '9999-12-31T23:59:59Z');
    expect($slot->start->format('Y'))->toBe('0001');
    expect($slot->end->format('Y'))->toBe('9999');
});

it('rejects fractional seconds before persistence', function (string $start, string $end): void {
    new TimeSlot(new DateTimeImmutable($start), new DateTimeImmutable($end));
})->with([
    ['2035-01-01T18:00:00.000001Z', '2035-01-01T18:00:01Z'],
    ['2035-01-01T18:00:00Z', '2035-01-01T18:00:00.900Z'],
])->throws(InvalidTimeSlot::class);

it('accepts a one-second interval across offsets', function (): void {
    $slot = new TimeSlot(new DateTimeImmutable('2035-01-01T18:00:00+03:00'), new DateTimeImmutable('2035-01-01T15:00:01Z'));
    expect($slot->end->getTimestamp() - $slot->start->getTimestamp())->toBe(1);
});

it('rejects invalid table identifiers outside HTTP', function (int $restaurantId, int $tableId): void {
    new TableId($restaurantId, $tableId);
})->with([
    [0, 1],
    [1, -1],
    [TableId::MAX_ID + 1, 1],
    [1, TableId::MAX_ID + 1],
])->throws(InvalidId::class);

it('accepts both ends of the table identifier range', function (): void {
    $tableId = new TableId(1, 2_147_483_647);
    expect($tableId->restaurantId)->toBe(1);
    expect($tableId->number)->toBe(2_147_483_647);
});
