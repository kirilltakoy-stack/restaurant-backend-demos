<?php

declare(strict_types=1);

namespace App\UI\Http\Request;

use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use DateTimeImmutable;
use LogicException;

/**
 * Создаёт интервал из дат, которые уже проверил RequestMapper::validate().
 */
final readonly class TimeSlotFactory
{
    public static function fromStrings(string $start, string $end): TimeSlot
    {
        return new TimeSlot(self::date($start), self::date($end));
    }

    private static function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!' . DATE_ATOM, $value);
        if ($date === false) {
            throw new LogicException('Dates must be validated before creating a time slot.');
        }

        return $date;
    }
}
