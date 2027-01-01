<?php

declare(strict_types=1);

namespace App\UI\Http\Response\V1\Search;

use App\Search\Fetcher\MenuHit;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(schema: 'SearchResponse', required: ['hits'], type: 'object')]
final readonly class SearchResponse implements JsonSerializable
{
    /** @param list<MenuHit> $hits */
    public function __construct(
        #[OA\Property(type: 'array', items: new OA\Items(
            required: ['id', 'name', 'group', 'price', 'items', 'markedName', 'markedItems'],
            properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'group', type: 'string'),
                new OA\Property(property: 'price', type: 'integer'),
                new OA\Property(property: 'items', type: 'string'),
                new OA\Property(property: 'markedName', type: 'string'),
                new OA\Property(property: 'markedItems', type: 'string'),
            ],
            type: 'object',
        ))]
        private array $hits,
    ) {
    }

    /** @return array{hits: list<MenuHit>} */
    #[Override]
    public function jsonSerialize(): array
    {
        return ['hits' => $this->hits];
    }
}
