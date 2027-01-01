<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'ValidationError',
    description: 'Ошибка входных данных',
    content: new OA\JsonContent(
        example: ['error' => 'Нужен корректный UUID.', 'code' => 'validation_failed'],
        allOf: [
            new OA\Schema(ref: ErrorResponse::class),
            new OA\Schema(properties: [new OA\Property(property: 'code', type: 'string', enum: ['validation_failed'])]),
        ],
    ),
)]
final readonly class ValidationError
{
}
