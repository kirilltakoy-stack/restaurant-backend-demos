<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Время события в формате RFC 3339 с секундами и часовым поясом.
 */
final readonly class EventTime
{
    // Без шаблона PHP принял бы и название пояса, например Europe/Paris.
    private const string PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00))$/D';

    public static function parse(string $value): ?DateTimeImmutable
    {
        if (preg_match(self::PATTERN, $value) !== 1) {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat('!' . DATE_ATOM, $value);
        // Для 31 февраля PHP вернёт дату в марте и только предупредит об этом.
        if ($time === false || DateTimeImmutable::getLastErrors() !== false) {
            return null;
        }

        // Нулевого года в PostgreSQL нет: запись завершалась бы ошибкой при каждой доставке.
        $year = (int) $time->setTimezone(new DateTimeZone('UTC'))->format('Y');

        return $year >= 1 && $year <= 9999 ? $time : null;
    }
}
