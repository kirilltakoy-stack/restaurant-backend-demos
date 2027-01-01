<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use DomainException;

/**
 * Ожидаемый отказ предметной области: клиент получает его текст и код.
 *
 * Исключения модулей наследуют одну из категорий: NotFound, Conflict, RuleViolation или InvalidValue.
 * Временный сбой внешней системы — это Unavailable.
 */
abstract class DomainError extends DomainException
{
    /**
     * Стабильный код для обработки в клиенте.
     */
    abstract public function errorCode(): string;
}
