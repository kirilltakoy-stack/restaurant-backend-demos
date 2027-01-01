<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use DateTimeImmutable;

/**
 * Время в колонках timestamptz. Типы дат DBAL отбрасывают доли секунды, а журналу они нужны.
 */
final readonly class DatabaseTime
{
    public static function format(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d H:i:s.uP');
    }

    public static function parse(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value);
    }
}
