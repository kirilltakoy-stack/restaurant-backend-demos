<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'NotFound',
    description: 'Запуск не найден',
    content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Запуск не найден.', 'code' => 'run_not_found']),
)]
final readonly class NotFound
{
}
