<?php

declare(strict_types=1);

namespace App\UI\Http\Response\V1\Booking;

use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(schema: 'Availability', required: ['tableIds'], type: 'object')]
final readonly class AvailabilityResponse implements JsonSerializable
{
    /** @param list<int> $tableIds */
    public function __construct(
        #[OA\Property(type: 'array', items: new OA\Items(type: 'integer'))]
        private array $tableIds,
    ) {
    }

    /** @return array{tableIds: list<int>} */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['tableIds' => $this->tableIds];
    }
}
