<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'NotFound',
    description: 'Бронь не найдена в этом запуске',
    content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Бронирование не найдено.', 'code' => 'booking_not_found']),
)]
final readonly class NotFound
{
}
