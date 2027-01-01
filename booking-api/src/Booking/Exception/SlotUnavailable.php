<?php

declare(strict_types=1);

namespace App\Booking\Exception;

use App\Shared\Exception\Conflict;
use Override;

final class SlotUnavailable extends Conflict
{
    #[Override]
    public function errorCode(): string
    {
        return 'slot_unavailable';
    }
}
