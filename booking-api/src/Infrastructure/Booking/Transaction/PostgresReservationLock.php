<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Transaction;

use App\Booking\Model\Table\ValueObject\TableId;
use App\Booking\Transaction\ReservationLock;
use Doctrine\DBAL\Connection;
use LogicException;
use Override;
use Symfony\Component\Uid\Uuid;

final readonly class PostgresReservationLock implements ReservationLock
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function lockRequest(Uuid $runId, Uuid $requestId): void
    {
        $this->acquire(sprintf('reservation-request:%s:%s', $runId->toRfc4122(), $requestId->toRfc4122()));
    }

    #[Override]
    public function lockTable(Uuid $runId, TableId $tableId): void
    {
        // Одновременные INSERT могут взаимно заблокироваться при проверке EXCLUDE.
        // Разные каналы и частично пересекающиеся интервалы должны ждать один и тот же ключ.
        $this->acquire(sprintf('reservation:%s:%d:%d', $runId->toRfc4122(), $tableId->restaurantId, $tableId->number));
    }

    private function acquire(string $key): void
    {
        // Без транзакции PostgreSQL снимет блокировку сразу после запроса.
        if (!$this->connection->isTransactionActive()) {
            throw new LogicException('Reservation locks require an active transaction.');
        }

        $this->connection->executeQuery(
            'SELECT pg_advisory_xact_lock(hashtextextended(:key, 0))',
            ['key' => $key],
        );
    }
}
