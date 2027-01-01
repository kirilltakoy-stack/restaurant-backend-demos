<?php

declare(strict_types=1);

namespace App\Booking\Specification;

use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use Psr\Clock\ClockInterface;

/**
 * Интервал подходит для новой брони: начало не в прошлом, длительность от 30 минут до 12 часов.
 */
final readonly class BookableSlotSpecification
{
    private const int MIN_DURATION = 30 * 60;
    private const int MAX_DURATION = 12 * 60 * 60;

    public function __construct(private ClockInterface $clock)
    {
    }

    public function isSatisfiedBy(TimeSlot $slot): bool
    {
        $duration = $slot->durationInSeconds();

        return $slot->start >= $this->clock->now()
            && $duration >= self::MIN_DURATION
            && $duration <= self::MAX_DURATION;
    }
}
