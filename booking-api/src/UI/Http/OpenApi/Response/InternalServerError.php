<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'InternalServerError',
    description: 'Внутренняя ошибка сервера',
    content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Внутренняя ошибка сервера.', 'code' => 'internal_error']),
)]
final readonly class InternalServerError
{
}
