<?php

declare(strict_types=1);

namespace App\UI\Http\Response\V1\Demo;

use App\Demo\Model\Run\Run;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(schema: 'UnconfirmedRun', required: ['error', 'code', 'id', 'eventId'], type: 'object')]
final readonly class UnconfirmedRunResponse implements JsonSerializable
{
    private function __construct(
        #[OA\Property(description: 'Текст для человека, может меняться.', type: 'string')]
        private string $error,
        #[OA\Property(type: 'string', enum: ['event_not_confirmed'])]
        private string $code,
        #[OA\Property(description: 'По этому UUID доступна история запуска.', type: 'string', format: 'uuid')]
        private string $id,
        #[OA\Property(type: 'string', format: 'uuid')]
        private string $eventId,
    ) {
    }

    public static function fromRun(Run $run): self
    {
        return new self(
            error: 'Брокер не подтвердил приём события.',
            code: 'event_not_confirmed',
            id: $run->id->toRfc4122(),
            eventId: $run->eventId->toRfc4122(),
        );
    }

    /** @return array{error: string, code: string, id: string, eventId: string} */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['error' => $this->error, 'code' => $this->code, 'id' => $this->id, 'eventId' => $this->eventId];
    }
}
