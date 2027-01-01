<?php

declare(strict_types=1);

namespace App\UI\Http\Action\V1\Demo;

use App\Demo\Command\StartRun;
use App\Demo\Exception\RunNotConfirmed;
use App\Demo\Model\Run\Run;
use App\UI\Http\JsonResponder;
use App\UI\Http\Middleware\RequestIdMiddleware;
use App\UI\Http\OpenApi\Response\BadGateway;
use App\UI\Http\OpenApi\Response\GatewayTimeout;
use App\UI\Http\OpenApi\Response\InternalServerError;
use App\UI\Http\OpenApi\Response\TooManyRequests;
use App\UI\Http\OpenApi\Response\ValidationError;
use App\UI\Http\Request\RequestMapper;
use App\UI\Http\Request\V1\Demo\StartRunRequest;
use App\UI\Http\Response\ErrorResponse;
use App\UI\Http\Response\V1\Demo\StartedRunResponse;
use App\UI\Http\Response\V1\Demo\UnconfirmedRunResponse;
use League\Tactician\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

#[OA\Post(
    path: '/v1/runs',
    operationId: 'startRun',
    description: 'Учебная касса составляет XML об оплате заказа №731 и отправляет его тем же путём, что и запрос в /v1/events. '
        . 'В сценарии contract_violation событие публикует неисправный отправитель в обход этих проверок.',
    summary: 'Запустить сценарий доставки',
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: StartRunRequest::class)),
    tags: ['Демонстрация'],
    responses: [
        new OA\Response(response: 202, description: 'Событие опубликовано', content: new OA\JsonContent(ref: StartedRunResponse::class)),
        new OA\Response(
            response: 400,
            description: 'Некорректный JSON',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => '400 Bad Request', 'code' => 'bad_request']),
        ),
        new OA\Response(
            response: 415,
            description: 'Неподдерживаемый Content-Type',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Требуется application/json.', 'code' => 'unsupported_media_type']),
        ),
        new OA\Response(ref: ValidationError::class, response: 422),
        new OA\Response(ref: TooManyRequests::class, response: 429),
        new OA\Response(ref: InternalServerError::class, response: 500),
        new OA\Response(ref: BadGateway::class, response: 502),
        new OA\Response(
            response: 503,
            description: 'С кодом event_not_confirmed запуск создан, но брокер не подтвердил событие: по id можно проверить, дошло ли оно. '
                . 'С кодом service_unavailable запуск не создан.',
            content: new OA\JsonContent(anyOf: [
                new OA\Schema(ref: UnconfirmedRunResponse::class),
                new OA\Schema(ref: ErrorResponse::class),
            ]),
        ),
        new OA\Response(ref: GatewayTimeout::class, response: 504),
    ],
)]
final readonly class StartRunAction
{
    public function __construct(
        private RequestMapper $mapper,
        private CommandBus $bus,
        private JsonResponder $json,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $data = $this->mapper->fromBody($request, StartRunRequest::class);
        try {
            /** @var Run $run */
            $run = $this->bus->handle(new StartRun\Command($data->scenario));
        } catch (RunNotConfirmed $exception) {
            $this->logger->error($exception->getMessage(), [
                'request_id' => $request->getAttribute(RequestIdMiddleware::ATTRIBUTE),
                'run_id' => $exception->run->id->toRfc4122(),
            ]);

            return $this->json->respond(UnconfirmedRunResponse::fromRun($exception->run), 503);
        }

        return $this->json->respond(StartedRunResponse::fromRun($run), 202);
    }
}
