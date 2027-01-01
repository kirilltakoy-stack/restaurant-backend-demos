<?php

declare(strict_types=1);

namespace App\UI\Http\Response\V1\Booking;

use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Model\Reservation\Status;
use App\Booking\Model\Table\ValueObject\TableId;
use App\UI\Http\Validation\DateTimeFormat;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(
    schema: 'Reservation',
    required: ['id', 'restaurantId', 'tableId', 'start', 'end', 'channel', 'status'],
    type: 'object',
)]
final readonly class ReservationResponse implements JsonSerializable
{
    public function __construct(
        #[OA\Property(type: 'string', format: 'uuid')]
        private string $id,
        #[OA\Property(type: 'integer', maximum: TableId::MAX_ID, minimum: TableId::MIN_ID)]
        private int $restaurantId,
        #[OA\Property(type: 'integer', maximum: TableId::MAX_ID, minimum: TableId::MIN_ID)]
        private int $tableId,
        #[OA\Property(type: 'string', format: 'date-time', pattern: DateTimeFormat::PATTERN)]
        private string $start,
        #[OA\Property(type: 'string', format: 'date-time', pattern: DateTimeFormat::PATTERN)]
        private string $end,
        #[OA\Property(type: 'string', enum: Channel::class)]
        private Channel $channel,
        #[OA\Property(type: 'string', enum: Status::class)]
        private Status $status,
    ) {
    }

    public static function fromReservation(Reservation $reservation): self
    {
        return new self(
            id: $reservation->id->toRfc4122(),
            restaurantId: $reservation->table->restaurantId,
            tableId: $reservation->table->tableId,
            start: $reservation->slot->start->format(DATE_ATOM),
            end: $reservation->slot->end->format(DATE_ATOM),
            channel: $reservation->channel,
            status: $reservation->status,
        );
    }

    /** @return array{id: string, restaurantId: int, tableId: int, start: string, end: string, channel: string, status: string} */
    #[Override]
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'restaurantId' => $this->restaurantId,
            'tableId' => $this->tableId,
            'start' => $this->start,
            'end' => $this->end,
            'channel' => $this->channel->value,
            'status' => $this->status->value,
        ];
    }
}
