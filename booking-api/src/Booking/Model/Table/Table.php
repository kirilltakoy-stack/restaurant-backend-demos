<?php

declare(strict_types=1);

namespace App\Booking\Model\Table;

use App\Booking\Model\Table\ValueObject\TableId;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'restaurant_tables')]
final class Table
{
    #[ORM\Id]
    #[ORM\Column(name: 'restaurant_id')]
    public private(set) int $restaurantId;

    #[ORM\Id]
    #[ORM\Column(name: 'table_id')]
    public private(set) int $tableId;

    public function __construct(TableId $id)
    {
        $this->restaurantId = $id->restaurantId;
        $this->tableId = $id->number;
    }

    public function id(): TableId
    {
        return new TableId(restaurantId: $this->restaurantId, number: $this->tableId);
    }
}
