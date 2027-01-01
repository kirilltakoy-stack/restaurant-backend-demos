<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Fetcher;

use App\Booking\Fetcher\AvailabilityFetcher;
use App\Booking\Model\Reservation\Status;
use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\ValueObject\RestaurantId;
use Doctrine\DBAL\Connection;
use Override;
use Symfony\Component\Uid\Uuid;

final readonly class DbalAvailabilityFetcher implements AvailabilityFetcher
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function fetch(Uuid $runId, RestaurantId $restaurantId, TimeSlot $slot): array
    {
        $overlapping = $this->connection->createQueryBuilder()
            ->select('1')
            ->from('reservations', 'r')
            ->where('r.restaurant_id = t.restaurant_id')
            ->andWhere('r.table_id = t.table_id')
            ->andWhere('r.run_id = :run')
            ->andWhere('r.status = :status')
            ->andWhere("tstzrange(r.starts_at, r.ends_at, '[)') && tstzrange(:start, :end, '[)')");

        // Параметры подзапроса задаём здесь: во внешний запрос попадает только его SQL.
        $ids = $this->connection->createQueryBuilder()
            ->select('t.table_id')
            ->from('restaurant_tables', 't')
            ->where('t.restaurant_id = :restaurant')
            ->andWhere(sprintf('NOT EXISTS (%s)', $overlapping->getSQL()))
            ->orderBy('t.table_id')
            ->setParameters([
                'restaurant' => $restaurantId->value,
                'run' => $runId->toRfc4122(),
                'status' => Status::Active->value,
                'start' => $slot->start->format(DATE_ATOM),
                'end' => $slot->end->format(DATE_ATOM),
            ])
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map(static function (mixed $id): int {
            if (!is_int($id) && !is_string($id)) {
                throw new \UnexpectedValueException('Invalid table ID in database.');
            }

            return (int) $id;
        }, $ids);
    }
}
