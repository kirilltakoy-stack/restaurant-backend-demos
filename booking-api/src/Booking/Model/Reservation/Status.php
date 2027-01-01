<?php

declare(strict_types=1);

namespace App\Booking\Model\Reservation;

enum Status: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}
