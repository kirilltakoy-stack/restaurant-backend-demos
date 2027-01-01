<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'TooManyRequests',
    description: 'Слишком много запросов. Бывает только на публичном стенде: частоту ограничивает Nginx, до приложения запрос не доходит',
    headers: [new OA\Header(header: 'Retry-After', description: 'Через сколько секунд повторить запрос', schema: new OA\Schema(type: 'integer', example: 1))],
    content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Слишком много запросов. Повторите через несколько секунд.', 'code' => 'too_many_requests']),
)]
final readonly class TooManyRequests
{
}
