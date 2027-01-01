<?php

declare(strict_types=1);

namespace App\Booking\Model\Reservation\ValueObject;

use App\Booking\Exception\InvalidTimeSlot;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Интервал [start, end): начало входит, конец не входит.
 */
#[ORM\Embeddable]
final readonly class TimeSlot
{
    // Границы 0001-01-01T00:00:00Z и 9999-12-31T23:59:59Z. Даты за ними PostgreSQL сохранит, но Doctrine не прочитает.
    private const int MIN_TIMESTAMP = -62_135_596_800;
    private const int MAX_TIMESTAMP = 253_402_300_799;

    #[ORM\Column(name: 'starts_at', type: Types::DATETIMETZ_IMMUTABLE)]
    public DateTimeImmutable $start;

    #[ORM\Column(name: 'ends_at', type: Types::DATETIMETZ_IMMUTABLE)]
    public DateTimeImmutable $end;

    public function __construct(DateTimeImmutable $start, DateTimeImmutable $end)
    {
        // При записи Doctrine отбрасывает доли секунды и может превратить короткий интервал в пустой.
        if ($start->getMicrosecond() !== 0 || $end->getMicrosecond() !== 0) {
            throw new InvalidTimeSlot('Время бронирования должно быть указано с точностью до секунды.');
        }
        if ($end <= $start) {
            throw new InvalidTimeSlot('Конец интервала должен быть позже начала.');
        }
        if ($start->getTimestamp() < self::MIN_TIMESTAMP || $end->getTimestamp() > self::MAX_TIMESTAMP) {
            throw new InvalidTimeSlot('Дата вне допустимого диапазона.');
        }

        $this->start = $start;
        $this->end = $end;
    }

    /**
     * Сравнивает моменты времени независимо от смещения.
     */
    public function equals(self $other): bool
    {
        return $this->start->getTimestamp() === $other->start->getTimestamp()
            && $this->end->getTimestamp() === $other->end->getTimestamp();
    }

    public function durationInSeconds(): int
    {
        return $this->end->getTimestamp() - $this->start->getTimestamp();
    }
}
