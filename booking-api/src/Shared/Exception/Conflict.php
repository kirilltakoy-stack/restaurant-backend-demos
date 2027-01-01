<?php

declare(strict_types=1);

namespace App\Shared\Exception;

/**
 * Действие несовместимо с текущим состоянием данных.
 */
abstract class Conflict extends DomainError
{
}
