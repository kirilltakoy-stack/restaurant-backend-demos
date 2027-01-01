<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi;

use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Status;

final readonly class ReservationExample
{
    public const string ID = '019f845c-f100-7b6c-8d55-95eefdf2ad81';

    public const array ACTIVE = [
        'id' => self::ID,
        'restaurantId' => 1,
        'tableId' => 2,
        'start' => '2035-01-01T18:00:00+00:00',
        'end' => '2035-01-01T20:00:00+00:00',
        'channel' => Channel::Web->value,
        'status' => Status::Active->value,
    ];
    public const array CANCELLED = [...self::ACTIVE, 'status' => Status::Cancelled->value];
}
