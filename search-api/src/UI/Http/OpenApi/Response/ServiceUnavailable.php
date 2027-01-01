<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'ServiceUnavailable',
    description: 'Поисковый индекс временно недоступен.',
    content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Сервис временно не может выполнить запрос.', 'code' => 'service_unavailable']),
)]
final readonly class ServiceUnavailable
{
}
