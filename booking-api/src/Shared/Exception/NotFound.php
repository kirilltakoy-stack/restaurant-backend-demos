<?php

declare(strict_types=1);

namespace App\Shared\Exception;

/**
 * Запрошенный объект не существует.
 */
abstract class NotFound extends DomainError
{
}
