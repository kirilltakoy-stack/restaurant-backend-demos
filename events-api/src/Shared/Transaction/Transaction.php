<?php

declare(strict_types=1);

namespace App\Shared\Transaction;

/**
 * Границы транзакции задаёт сценарий. Все изменения сохраняются вместе или не сохраняются совсем.
 */
interface Transaction
{
    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    public function run(callable $operation): mixed;
}
