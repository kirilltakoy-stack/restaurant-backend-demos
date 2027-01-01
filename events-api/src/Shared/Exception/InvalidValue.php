<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Override;

/**
 * Значение имеет неверный формат или выходит за допустимый диапазон.
 */
abstract class InvalidValue extends DomainError
{
    #[Override]
    final public function errorCode(): string
    {
        return 'validation_failed';
    }
}
