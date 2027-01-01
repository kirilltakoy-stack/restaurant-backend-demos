<?php

declare(strict_types=1);

use App\Booking\Model\Reservation\Channel;
use App\UI\Http\Response\V1\Booking\AvailabilityResponse;
use App\UI\Http\Response\V1\Booking\ReservationResponse;

it('serializes only the public fields of a reservation and snapshots its status', function (Channel $channel): void {
    $reservation = testReservation(
        slot: testSlot('2035-01-01T18:00:00+05:30', '2035-01-01T20:00:00+05:30'),
        channel: $channel,
    );
    $active = ReservationResponse::fromReservation($reservation);
    $reservation->cancel(new DateTimeImmutable('2030-01-01T00:00:00Z'));
    $cancelled = ReservationResponse::fromReservation($reservation);

    $expected = [
        'id' => $reservation->id->toRfc4122(),
        'restaurantId' => 1,
        'tableId' => 2,
        'start' => '2035-01-01T18:00:00+05:30',
        'end' => '2035-01-01T20:00:00+05:30',
        'channel' => $channel->value,
        'status' => 'active',
    ];
    expect($active->jsonSerialize())->toBe($expected);
    expect($cancelled->jsonSerialize())->toBe([...$expected, 'status' => 'cancelled']);
})->with([Channel::Web, Channel::App]);

it('encodes an empty list of available tables as an array', function (): void {
    expect(json_encode(new AvailabilityResponse([]), JSON_THROW_ON_ERROR))->toBe('{"tableIds":[]}');
});
