<?php

declare(strict_types=1);

namespace App\Booking\Exception;

use App\Shared\Exception\RuleViolation;
use Override;

final class BookingNotAllowed extends RuleViolation
{
    #[Override]
    public function errorCode(): string
    {
        return 'booking_not_allowed';
    }
}
