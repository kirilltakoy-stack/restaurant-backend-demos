<?php

declare(strict_types=1);

namespace App\Booking\Exception;

use App\Shared\Exception\RuleViolation;
use Override;

final class RequestMismatch extends RuleViolation
{
    #[Override]
    public function errorCode(): string
    {
        return 'idempotency_key_mismatch';
    }
}
