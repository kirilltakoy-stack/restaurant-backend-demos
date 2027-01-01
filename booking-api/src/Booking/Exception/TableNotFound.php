<?php

declare(strict_types=1);

namespace App\Booking\Exception;

use App\Shared\Exception\NotFound;
use Override;

final class TableNotFound extends NotFound
{
    #[Override]
    public function errorCode(): string
    {
        return 'table_not_found';
    }
}
