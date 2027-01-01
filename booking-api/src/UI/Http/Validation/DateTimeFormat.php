<?php

declare(strict_types=1);

namespace App\UI\Http\Validation;

/**
 * Формат даты и времени, общий для разбора запросов и описания API.
 */
final readonly class DateTimeFormat
{
    public const string PATTERN = '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(Z|[+-](?:0[0-9]|1[0-3]):[0-5][0-9]|[+-]14:00)$';
}
