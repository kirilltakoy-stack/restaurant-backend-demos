<?php

declare(strict_types=1);

namespace App\Booking\Fetcher;

use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\ValueObject\RestaurantId;
use Symfony\Component\Uid\Uuid;

interface AvailabilityFetcher
{
    /**
     * Для неизвестного ресторана возвращает пустой список.
     *
     * @return list<int>
     */
    public function fetch(Uuid $runId, RestaurantId $restaurantId, TimeSlot $slot): array;
}
