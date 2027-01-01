<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Response;

use App\UI\Http\Response\ErrorResponse;
use OpenApi\Attributes as OA;

#[OA\Response(
    response: 'BadGateway',
    description: 'Нет ответа от приложения',
    content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Не удалось получить ответ от приложения.', 'code' => 'bad_gateway']),
)]
final readonly class BadGateway
{
}
