<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Shared\Transaction\Transaction;
use Doctrine\DBAL\Connection;
use Override;

final readonly class DbalTransaction implements Transaction
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function run(callable $operation): mixed
    {
        return $this->connection->transactional(static fn () => $operation());
    }
}
