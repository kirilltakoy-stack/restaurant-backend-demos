<?php

declare(strict_types=1);

namespace App\UI\Http\Action\V1\Booking;

use App\Booking\Fetcher\AvailabilityFetcher;
use App\Booking\Model\Table\ValueObject\TableId;
use App\UI\Http\JsonResponder;
use App\UI\Http\OpenApi\Parameter\Run;
use App\UI\Http\OpenApi\Response\BadGateway;
use App\UI\Http\OpenApi\Response\GatewayTimeout;
use App\UI\Http\OpenApi\Response\InternalServerError;
use App\UI\Http\OpenApi\Response\ServiceUnavailable;
use App\UI\Http\OpenApi\Response\TooManyRequests;
use App\UI\Http\OpenApi\Response\ValidationError;
use App\UI\Http\Request\RequestMapper;
use App\UI\Http\Request\RequestUuids;
use App\UI\Http\Request\V1\Booking\AvailabilityRequest;
use App\UI\Http\Response\V1\Booking\AvailabilityResponse;
use App\UI\Http\Validation\DateTimeFormat;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[OA\Get(
    path: '/v1/tables/availability',
    operationId: 'getTableAvailability',
    description: 'Для неизвестного ресторана возвращается пустой список. Правила длительности и прошедшего времени проверяются только при создании брони.',
    summary: 'Свободные столы за весь интервал',
    tags: ['Столы'],
    parameters: [
        new OA\Parameter(ref: Run::class),
        new OA\Parameter(name: 'restaurantId', in: 'query', required: true, schema: new OA\Schema(type: 'integer', maximum: TableId::MAX_ID, minimum: TableId::MIN_ID), example: 1),
        new OA\Parameter(name: 'start', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date-time', pattern: DateTimeFormat::PATTERN), example: '2035-01-01T18:00:00Z'),
        new OA\Parameter(name: 'end', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date-time', pattern: DateTimeFormat::PATTERN), example: '2035-01-01T20:00:00Z'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Столы, свободные на весь интервал',
            content: new OA\JsonContent(
                ref: AvailabilityResponse::class,
                example: ['tableIds' => [1, 2, 3]],
            ),
        ),
        new OA\Response(ref: ValidationError::class, response: 422),
        new OA\Response(ref: TooManyRequests::class, response: 429),
        new OA\Response(ref: InternalServerError::class, response: 500),
        new OA\Response(ref: BadGateway::class, response: 502),
        new OA\Response(ref: ServiceUnavailable::class, response: 503),
        new OA\Response(ref: GatewayTimeout::class, response: 504),
    ],
)]
final readonly class AvailabilityAction
{
    public function __construct(
        private RequestMapper $mapper,
        private RequestUuids $uuids,
        private JsonResponder $json,
        private AvailabilityFetcher $availabilityFetcher,
    ) {
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $runId = $this->uuids->runId($request);
        $dto = $this->mapper->fromQuery($request, AvailabilityRequest::class);
        // Типы параметров маппер уже проверил. Среди значений сначала проверяем ресторан, затем даты.
        $restaurantId = $dto->restaurantId();
        $this->mapper->validate($dto);

        $tables = $this->availabilityFetcher->fetch(runId: $runId, restaurantId: $restaurantId, slot: $dto->slot());

        return $this->json->respond(new AvailabilityResponse(tableIds: $tables));
    }
}
