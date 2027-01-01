<?php

declare(strict_types=1);

namespace App\UI\Http\Action\V1\Booking;

use App\Booking\Query\ViewReservationQuery;
use App\UI\Http\JsonResponder;
use App\UI\Http\OpenApi\Parameter\ReservationId;
use App\UI\Http\OpenApi\Parameter\Run;
use App\UI\Http\OpenApi\ReservationExample;
use App\UI\Http\OpenApi\Response\BadGateway;
use App\UI\Http\OpenApi\Response\GatewayTimeout;
use App\UI\Http\OpenApi\Response\InternalServerError;
use App\UI\Http\OpenApi\Response\NotFound;
use App\UI\Http\OpenApi\Response\ServiceUnavailable;
use App\UI\Http\OpenApi\Response\TooManyRequests;
use App\UI\Http\OpenApi\Response\ValidationError;
use App\UI\Http\Request\RequestUuids;
use App\UI\Http\Response\V1\Booking\ReservationResponse;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[OA\Get(
    path: '/v1/reservations/{id}',
    operationId: 'getReservation',
    summary: 'Получить бронь',
    tags: ['Бронирования'],
    parameters: [
        new OA\Parameter(ref: Run::class),
        new OA\Parameter(ref: ReservationId::class),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Текущее состояние брони',
            content: new OA\JsonContent(ref: ReservationResponse::class, example: ReservationExample::ACTIVE),
        ),
        new OA\Response(ref: NotFound::class, response: 404),
        new OA\Response(ref: ValidationError::class, response: 422),
        new OA\Response(ref: TooManyRequests::class, response: 429),
        new OA\Response(ref: InternalServerError::class, response: 500),
        new OA\Response(ref: BadGateway::class, response: 502),
        new OA\Response(ref: ServiceUnavailable::class, response: 503),
        new OA\Response(ref: GatewayTimeout::class, response: 504),
    ],
)]
final readonly class ViewAction
{
    public function __construct(
        private RequestUuids $uuids,
        private JsonResponder $json,
        private ViewReservationQuery $query,
    ) {
    }

    /** @param array{id: string} $args */
    public function __invoke(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $reservation = $this->query->execute(
            runId: $this->uuids->runId($request),
            id: $this->uuids->uuid($args['id']),
        );

        return $this->json->respond(ReservationResponse::fromReservation($reservation));
    }
}
