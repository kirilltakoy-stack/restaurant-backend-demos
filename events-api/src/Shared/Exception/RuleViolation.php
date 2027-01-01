<?php

declare(strict_types=1);

namespace App\Shared\Exception;

/**
 * Данные корректны, но нарушают бизнес-правило.
 */
abstract class RuleViolation extends DomainError
{
}
