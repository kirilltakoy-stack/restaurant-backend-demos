<?php

declare(strict_types=1);

namespace App\UI\Http\Action\V1\Demo;

use App\Demo\Query\ViewHistoryQuery;
use App\UI\Http\JsonResponder;
use App\UI\Http\OpenApi\Response\BadGateway;
use App\UI\Http\OpenApi\Response\GatewayTimeout;
use App\UI\Http\OpenApi\Response\InternalServerError;
use App\UI\Http\OpenApi\Response\NotFound;
use App\UI\Http\OpenApi\Response\ServiceUnavailable;
use App\UI\Http\OpenApi\Response\TooManyRequests;
use App\UI\Http\OpenApi\Response\ValidationError;
use App\UI\Http\Request\RequestUuids;
use App\UI\Http\Response\V1\Demo\RunHistoryResponse;
use OpenApi\Attributes as OA;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[OA\Get(
    path: '/v1/runs/{id}',
    operationId: 'getRun',
    summary: 'Получить историю обработки',
    tags: ['Демонстрация'],
    parameters: [
        new OA\Parameter(
            name: 'id',
            description: 'UUID из ответа на запуск.',
            in: 'path',
            required: true,
            schema: new OA\Schema(type: 'string', format: 'uuid'),
        ),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Состояние запуска', content: new OA\JsonContent(ref: RunHistoryResponse::class)),
        new OA\Response(ref: NotFound::class, response: 404),
        new OA\Response(ref: ValidationError::class, response: 422),
        new OA\Response(ref: TooManyRequests::class, response: 429),
        new OA\Response(ref: InternalServerError::class, response: 500),
        new OA\Response(ref: BadGateway::class, response: 502),
        new OA\Response(ref: ServiceUnavailable::class, response: 503),
        new OA\Response(ref: GatewayTimeout::class, response: 504),
    ],
)]
final readonly class ViewRunAction
{
    public function __construct(
        private RequestUuids $uuids,
        private ViewHistoryQuery $query,
        private ClockInterface $clock,
        private JsonResponder $json,
    ) {
    }

    /** @param array{id: string} $args */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $history = $this->query->execute($this->uuids->uuid($args['id']));

        return $this->json->respond(RunHistoryResponse::fromHistory($history, $this->clock->now()));
    }
}
