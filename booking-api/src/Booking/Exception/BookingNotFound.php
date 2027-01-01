<?php

declare(strict_types=1);

namespace App\Booking\Exception;

use App\Shared\Exception\NotFound;
use Override;

final class BookingNotFound extends NotFound
{
    #[Override]
    public function errorCode(): string
    {
        return 'booking_not_found';
    }
}
