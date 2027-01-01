<?php

declare(strict_types=1);

namespace App\UI\Http\Action;

use App\Shared\Health\Dependency;
use App\UI\Http\JsonResponder;
use App\UI\Http\Response\HealthResponse;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[OA\Get(
    path: '/health',
    operationId: 'getHealth',
    description: 'На общем сайте портфолио этот маршрут закрыт, он доступен только при самостоятельном запуске сервиса. '
        . 'Проверяет соединения HTTP-сервиса с базой и брокером. Состояние обработчика очереди сюда не входит.',
    summary: 'Проверить состояние сервиса',
    tags: ['Состояние'],
    responses: [
        new OA\Response(response: 200, description: 'База и брокер доступны', content: new OA\JsonContent(ref: HealthResponse::class)),
        new OA\Response(response: 503, description: 'База или брокер недоступны', content: new OA\JsonContent(ref: HealthResponse::class)),
    ],
)]
final readonly class HealthAction
{
    /** @param list<Dependency> $dependencies */
    public function __construct(private array $dependencies, private JsonResponder $json)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $checks = [];
        foreach ($this->dependencies as $dependency) {
            $checks[$dependency->name()] = $dependency->isAvailable();
        }

        return $this->json->respond(new HealthResponse($checks), in_array(false, $checks, true) ? 503 : 200);
    }
}
