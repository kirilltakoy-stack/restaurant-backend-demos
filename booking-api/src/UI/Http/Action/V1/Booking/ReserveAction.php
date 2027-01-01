<?php

declare(strict_types=1);

namespace App\UI\Http\Action\V1\Booking;

use App\Booking\Command\Reserve\Command;
use App\Booking\Model\Reservation\Reservation;
use App\UI\Http\JsonResponder;
use App\UI\Http\OpenApi\Parameter\Run;
use App\UI\Http\OpenApi\ReservationExample;
use App\UI\Http\OpenApi\Response\BadGateway;
use App\UI\Http\OpenApi\Response\GatewayTimeout;
use App\UI\Http\OpenApi\Response\InternalServerError;
use App\UI\Http\OpenApi\Response\ServiceUnavailable;
use App\UI\Http\OpenApi\Response\TooManyRequests;
use App\UI\Http\Request\RequestMapper;
use App\UI\Http\Request\RequestUuids;
use App\UI\Http\Request\V1\Booking\ReserveRequest;
use App\UI\Http\Response\ErrorResponse;
use App\UI\Http\Response\V1\Booking\ReservationResponse;
use League\Tactician\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

#[OA\Post(
    path: '/v1/reservations',
    operationId: 'createReservation',
    description: 'Начало не может быть в прошлом, длительность — от 30 минут до 12 часов. Сохраняется только успешная заявка. Повтор с тем же ключом в том же запуске возвращает текущее состояние брони, '
        . 'включая отмену. Время сравнивается по моментам. Изменение ресторана, стола, интервала или канала с тем же ключом даёт 422. '
        . 'После 409 ключ свободен. Без ключа каждая заявка обрабатывается отдельно.',
    summary: 'Забронировать стол',
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: ReserveRequest::class)),
    tags: ['Бронирования'],
    parameters: [
        new OA\Parameter(ref: Run::class),
        new OA\Parameter(
            name: 'Idempotency-Key',
            description: 'UUID одной заявки. Для повторной отправки сохраните оба заголовка, для новой заявки смените ключ.',
            in: 'header',
            required: false,
            schema: new OA\Schema(type: 'string', format: 'uuid'),
        ),
    ],
    responses: [
        new OA\Response(
            response: 201,
            description: 'Бронь создана. Повтор успешной заявки с тем же ключом тоже даёт 201: исходный ID и актуальный статус, время в UTC. После отмены вернётся 201 со статусом cancelled.',
            content: new OA\JsonContent(ref: ReservationResponse::class, example: ReservationExample::ACTIVE),
        ),
        new OA\Response(
            response: 400,
            description: 'Невалидный JSON',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => '400 Bad Request', 'code' => 'bad_request']),
        ),
        new OA\Response(
            response: 404,
            description: 'Стол не найден в ресторане',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Стол в этом ресторане не найден.', 'code' => 'table_not_found']),
        ),
        new OA\Response(
            response: 409,
            description: 'Интервал пересекается с активной бронью',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Стол уже занят на это время.', 'code' => 'slot_unavailable']),
        ),
        new OA\Response(
            response: 415,
            description: 'Ожидается JSON',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Требуется application/json.', 'code' => 'unsupported_media_type']),
        ),
        new OA\Response(
            response: 422,
            description: 'Ошибка входных данных (validation_failed), нарушение правил бронирования (booking_not_allowed) '
                . 'или другие параметры под использованным ключом (idempotency_key_mismatch)',
            content: new OA\JsonContent(
                examples: [
                    new OA\Examples(
                        example: 'validation_failed',
                        summary: 'Неверный формат или диапазон поля',
                        value: ['error' => 'Нужен корректный UUID.', 'code' => 'validation_failed'],
                    ),
                    new OA\Examples(
                        example: 'booking_not_allowed',
                        summary: 'Время в прошлом или недопустимая длительность',
                        value: ['error' => 'Начало брони не может быть в прошлом, а длительность должна быть от 30 минут до 12 часов.', 'code' => 'booking_not_allowed'],
                    ),
                    new OA\Examples(
                        example: 'idempotency_key_mismatch',
                        summary: 'Ключ уже использован для другой заявки',
                        value: ['error' => 'Ключ уже использован для другой заявки.', 'code' => 'idempotency_key_mismatch'],
                    ),
                ],
                allOf: [
                    new OA\Schema(ref: ErrorResponse::class),
                    new OA\Schema(properties: [
                        new OA\Property(
                            property: 'code',
                            type: 'string',
                            enum: ['validation_failed', 'booking_not_allowed', 'idempotency_key_mismatch'],
                        ),
                    ]),
                ],
            ),
        ),
        new OA\Response(ref: TooManyRequests::class, response: 429),
        new OA\Response(ref: InternalServerError::class, response: 500),
        new OA\Response(ref: BadGateway::class, response: 502),
        new OA\Response(ref: ServiceUnavailable::class, response: 503),
        new OA\Response(ref: GatewayTimeout::class, response: 504),
    ],
)]
final readonly class ReserveAction
{
    public function __construct(
        private RequestMapper $mapper,
        private RequestUuids $uuids,
        private JsonResponder $json,
        private CommandBus $bus,
    ) {
    }

    public function __invoke(ServerRequestInterface $request): ResponseInterface
    {
        $dto = $this->mapper->fromBody($request, ReserveRequest::class);
        $runId = $this->uuids->runId($request);
        // Типы полей маппер уже проверил. Среди значений сначала проверяем UUID запуска, затем стол и только потом даты.
        $tableId = $dto->tableId();
        $this->mapper->validate($dto);

        $command = new Command(
            runId: $runId,
            tableId: $tableId,
            slot: $dto->slot(),
            channel: $dto->channel,
            requestId: $this->uuids->idempotencyKey($request),
        );
        $reservation = $this->bus->handle($command);
        assert($reservation instanceof Reservation);

        return $this->json->respond(ReservationResponse::fromReservation($reservation), 201);
    }
}
