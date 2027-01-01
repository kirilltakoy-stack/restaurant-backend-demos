<?php

declare(strict_types=1);

namespace App\UI\Http\OpenApi\Parameter;

use OpenApi\Attributes as OA;

#[OA\Parameter(
    parameter: 'Run',
    name: 'X-Demo-Run',
    description: 'Создайте UUID для нового запуска и передавайте его во всех запросах этого сценария.',
    in: 'header',
    required: true,
    schema: new OA\Schema(type: 'string', format: 'uuid'),
    example: 'a841b805-7844-44de-861a-feb6143de04d',
)]
final readonly class Run
{
}
