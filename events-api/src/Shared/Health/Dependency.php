<?php

declare(strict_types=1);

namespace App\Shared\Health;

/**
 * Внешняя система, без которой сервис не работает.
 */
interface Dependency
{
    public function name(): string;

    public function isAvailable(): bool;
}
