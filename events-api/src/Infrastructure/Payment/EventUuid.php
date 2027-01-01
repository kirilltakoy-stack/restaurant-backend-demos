<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment;

use Symfony\Component\Uid\Uuid;

/**
 * Идентификаторы в уведомлении кассы и в сообщении очереди. Правила одинаковы для XML и JSON.
 */
final readonly class EventUuid
{
    // Uuid::isValid() пропускает нулевой UUID и неизвестные версии.
    private const string PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di';

    public static function parse(string $value): ?Uuid
    {
        return preg_match(self::PATTERN, $value) === 1 ? Uuid::fromString($value) : null;
    }
}
