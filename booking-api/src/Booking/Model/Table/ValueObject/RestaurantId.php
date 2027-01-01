<?php

declare(strict_types=1);

namespace App\Booking\Model\Table\ValueObject;

use App\Booking\Exception\InvalidId;

final readonly class RestaurantId
{
    public function __construct(public int $value)
    {
        if ($value < TableId::MIN_ID || $value > TableId::MAX_ID) {
            throw new InvalidId(TableId::ID_ERROR);
        }
    }
}
