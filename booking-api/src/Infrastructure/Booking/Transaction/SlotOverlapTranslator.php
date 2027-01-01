<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Transaction;

use App\Booking\Exception\SlotUnavailable;
use App\Infrastructure\Persistence\Doctrine\DatabaseErrorTranslator;
use Doctrine\DBAL\Exception\DriverException;
use Override;

final readonly class SlotOverlapTranslator implements DatabaseErrorTranslator
{
    private const string EXCLUSION_VIOLATION = '23P01';
    private const string CONSTRAINT = 'no_overlapping_reservations';

    #[Override]
    public function translate(DriverException $error): ?SlotUnavailable
    {
        // Код 23P01 общий для всех ограничений EXCLUDE, поэтому сверяем и имя.
        if ($error->getSQLState() !== self::EXCLUSION_VIOLATION || !str_contains($error->getMessage(), self::CONSTRAINT)) {
            return null;
        }

        return new SlotUnavailable('Стол уже занят на это время.', previous: $error);
    }
}
