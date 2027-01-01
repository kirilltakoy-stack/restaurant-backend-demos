<?php

declare(strict_types=1);

namespace App\Booking\Model\Reservation;

enum Channel: string
{
    case Web = 'web';
    case App = 'app';
}
