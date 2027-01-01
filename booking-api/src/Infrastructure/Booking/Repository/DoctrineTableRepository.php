<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Repository;

use App\Booking\Exception\TableNotFound;
use App\Booking\Model\Table\Table;
use App\Booking\Model\Table\ValueObject\TableId;
use App\Booking\Repository\TableRepository;
use App\Infrastructure\Persistence\Doctrine\AbstractRepository;
use Override;

/** @extends AbstractRepository<Table> */
final readonly class DoctrineTableRepository extends AbstractRepository implements TableRepository
{
    #[Override]
    public function get(TableId $id): Table
    {
        return $this->entities()->find([
            'restaurantId' => $id->restaurantId,
            'tableId' => $id->number,
        ]) ?? throw new TableNotFound('Стол в этом ресторане не найден.');
    }

    #[Override]
    protected function modelClass(): string
    {
        return Table::class;
    }
}
