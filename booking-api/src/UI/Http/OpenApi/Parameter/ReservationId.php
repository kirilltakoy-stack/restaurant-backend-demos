<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Parameter;

use App\UI\Http\OpenApi\ReservationExample;
use OpenApi\Attributes as OA;

#[OA\Parameter(
    parameter: 'ReservationId',
    name: 'id',
    description: 'UUID из ответа на создание брони.',
    in: 'path',
    required: true,
    schema: new OA\Schema(type: 'string', format: 'uuid'),
    example: ReservationExample::ID,
)]
final readonly class ReservationId
{
}
