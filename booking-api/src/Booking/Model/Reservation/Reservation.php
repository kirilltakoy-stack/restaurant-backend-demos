<?php

declare(strict_types=1);

namespace App\Booking\Model\Reservation;

use App\Booking\Exception\VisitFinished;
use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\Table;
use App\Booking\Model\Table\ValueObject\TableId;
use App\Shared\Model\Timestamps;
use App\Shared\Model\UuidIdentity;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'reservations')]
// Пересечения активных броней запрещает EXCLUDE в миграции, в разметке его описать нельзя.
// Брони без ключа не конфликтуют: PostgreSQL считает значения NULL разными.
#[ORM\UniqueConstraint(name: 'reservations_run_request_unique', columns: ['run_id', 'request_id'])]
final class Reservation
{
    use Timestamps;
    use UuidIdentity;

    // Один запуск демо объединяет запросы двух каналов и изолирует их от других посетителей.
    #[ORM\Column(name: 'run_id', type: Uuid::class)]
    public readonly Uuid $runId;

    // Идентификатор исходной заявки сохраняется и после отмены брони.
    #[ORM\Column(name: 'request_id', type: Uuid::class, nullable: true)]
    public readonly ?Uuid $requestId;

    // У стола только ключевые поля. При ленивой загрузке Doctrine считает его изменённым и шлёт лишний UPDATE.
    #[ORM\ManyToOne(fetch: 'EAGER')]
    #[ORM\JoinColumn(name: 'restaurant_id', referencedColumnName: 'restaurant_id', nullable: false)]
    #[ORM\JoinColumn(name: 'table_id', referencedColumnName: 'table_id', nullable: false)]
    public readonly Table $table;

    #[ORM\Embedded(class: TimeSlot::class, columnPrefix: false)]
    public readonly TimeSlot $slot;

    #[ORM\Column(enumType: Channel::class)]
    public readonly Channel $channel;

    #[ORM\Column(enumType: Status::class)]
    public private(set) Status $status;

    public function __construct(
        Uuid $id,
        Uuid $runId,
        Table $table,
        TimeSlot $slot,
        Channel $channel,
        DateTimeImmutable $createdAt,
        ?Uuid $requestId = null,
    ) {
        $this->id = $id;
        $this->runId = $runId;
        $this->requestId = $requestId;
        $this->table = $table;
        $this->slot = $slot;
        $this->channel = $channel;
        $this->status = Status::Active;
        $this->createdAt = $createdAt;
        $this->updatedAt = null;
    }

    public function matches(TableId $tableId, TimeSlot $slot, Channel $channel): bool
    {
        return $this->table->id()->equals($tableId) && $this->slot->equals($slot) && $this->channel === $channel;
    }

    /**
     * Повторная отмена допустима и не меняет состояние брони, даже после окончания визита.
     *
     * @throws VisitFinished
     */
    public function cancel(DateTimeImmutable $now): void
    {
        if ($this->status === Status::Cancelled) {
            return;
        }
        if ($this->slot->end <= $now) {
            throw new VisitFinished('Визит уже завершён, отменить бронь нельзя.');
        }

        $this->status = Status::Cancelled;
        $this->updatedAt = $now;
    }
}
