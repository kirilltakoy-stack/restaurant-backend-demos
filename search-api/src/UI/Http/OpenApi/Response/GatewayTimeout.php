<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'GatewayTimeout',
    description: 'Истекло время ожидания ответа приложения',
    content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Время ожидания ответа приложения истекло.', 'code' => 'gateway_timeout']),
)]
final readonly class GatewayTimeout
{
}
