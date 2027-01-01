<?php

declare(strict_types=1);

namespace App\UI\Http\Response;

use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(
    schema: 'Health',
    required: ['status', 'checks'],
    properties: [new OA\Property(property: 'status', type: 'string', enum: ['ok', 'unavailable'])],
    type: 'object',
)]
final readonly class HealthResponse implements JsonSerializable
{
    /** @param array<string, bool> $checks */
    public function __construct(
        #[OA\Property(
            type: 'object',
            example: ['database' => true, 'broker' => true],
            additionalProperties: new OA\AdditionalProperties(type: 'boolean'),
        )]
        private array $checks,
    ) {
    }

    /** @return array{status: string, checks: array<string, bool>} */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['status' => in_array(false, $this->checks, true) ? 'unavailable' : 'ok', 'checks' => $this->checks];
    }
}
