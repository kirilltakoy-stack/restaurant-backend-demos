<?php

declare(strict_types=1);

namespace App\Booking\Repository;

use App\Booking\Exception\TableNotFound;
use App\Booking\Model\Table\Table;
use App\Booking\Model\Table\ValueObject\TableId;

interface TableRepository
{
    /**
     * @throws TableNotFound
     */
    public function get(TableId $id): Table;
}
