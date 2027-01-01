<?php

declare(strict_types=1);

namespace App\UI\Http\Response\V1\Demo;

use App\Demo\Model\Run\Run;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(schema: 'StartedRun', required: ['id', 'eventId', 'status'], type: 'object')]
final readonly class StartedRunResponse implements JsonSerializable
{
    private function __construct(
        #[OA\Property(type: 'string', format: 'uuid')]
        private string $id,
        #[OA\Property(description: 'Идентификатор события кассы.', type: 'string', format: 'uuid')]
        private string $eventId,
        #[OA\Property(type: 'string', enum: ['published'])]
        private string $status,
    ) {
    }

    public static function fromRun(Run $run): self
    {
        return new self($run->id->toRfc4122(), $run->eventId->toRfc4122(), 'published');
    }

    /** @return array{id: string, eventId: string, status: string} */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'eventId' => $this->eventId, 'status' => $this->status];
    }
}
