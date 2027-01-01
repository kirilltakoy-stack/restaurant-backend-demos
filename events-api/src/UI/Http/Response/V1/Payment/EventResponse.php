<?php

declare(strict_types=1);

namespace App\UI\Http\Response\V1\Payment;

use App\Payment\Event\OrderPaid;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(schema: 'AcceptedEvent', required: ['eventId', 'status'], type: 'object')]
final readonly class EventResponse implements JsonSerializable
{
    private function __construct(
        #[OA\Property(type: 'string', format: 'uuid')]
        private string $eventId,
        #[OA\Property(type: 'string', enum: ['published'])]
        private string $status,
    ) {
    }

    public static function fromEvent(OrderPaid $event): self
    {
        return new self($event->eventId->toRfc4122(), 'published');
    }

    /** @return array{eventId: string, status: string} */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['eventId' => $this->eventId, 'status' => $this->status];
    }
}
