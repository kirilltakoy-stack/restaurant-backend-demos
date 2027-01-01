<?php

declare(strict_types=1);

namespace App\UI\Http\Action\V1\Payment;

use App\Payment\Command\PublishOrderPaid;
use App\Payment\Notification\OrderPaidReader;
use App\UI\Http\JsonResponder;
use App\UI\Http\OpenApi\Response\BadGateway;
use App\UI\Http\OpenApi\Response\GatewayTimeout;
use App\UI\Http\OpenApi\Response\InternalServerError;
use App\UI\Http\OpenApi\Response\ServiceUnavailable;
use App\UI\Http\OpenApi\Response\ValidationError;
use App\UI\Http\Request\XmlBody;
use App\UI\Http\Response\ErrorResponse;
use App\UI\Http\Response\V1\Payment\EventResponse;
use League\Tactician\CommandBus;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\Uid\Uuid;

#[OA\Post(
    path: '/v1/events',
    operationId: 'acceptEvent',
    description: 'На общем сайте портфолио этот маршрут закрыт, он доступен только при самостоятельном запуске сервиса. '
        . 'Ответ 202 означает, что брокер принял событие. Оплату записывает обработчик очереди. '
        . 'Если пришёл 503 или ответа нет, повторите запрос с тем же EventId: второй записи не будет.',
    summary: 'Принять XML-уведомление кассы',
    requestBody: new OA\RequestBody(
        description: 'Элементы идут в указанном порядке, без атрибутов и DTD, в UTF-8. Amount — сумма в копейках. '
            . 'GuestId необязателен: если касса не знает гостя, элемент не передают.',
        required: true,
        content: new OA\MediaType(
            mediaType: 'application/xml',
            schema: new OA\Schema(type: 'string', maxLength: XmlBody::MAX_BYTES),
            example: <<<'XML'
                <OrderPaid>
                    <EventId>019b52ab-1442-7000-8000-000000000001</EventId>
                    <OrderNumber>731</OrderNumber>
                    <Amount>159900</Amount>
                    <Currency>RUB</Currency>
                    <OccurredAt>2026-12-29T18:30:00Z</OccurredAt>
                    <GuestId>019b52ab-1442-7000-8000-000000000003</GuestId>
                </OrderPaid>
                XML,
        ),
    ),
    tags: ['События'],
    responses: [
        new OA\Response(response: 202, description: 'Событие опубликовано', content: new OA\JsonContent(ref: EventResponse::class)),
        new OA\Response(
            response: 413,
            description: 'Тело запроса слишком большое',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Тело запроса слишком большое.', 'code' => 'payload_too_large']),
        ),
        new OA\Response(
            response: 415,
            description: 'Неподдерживаемый Content-Type',
            content: new OA\JsonContent(ref: ErrorResponse::class, example: ['error' => 'Требуется application/xml.', 'code' => 'unsupported_media_type']),
        ),
        new OA\Response(ref: ValidationError::class, response: 422),
        new OA\Response(ref: InternalServerError::class, response: 500),
        new OA\Response(ref: BadGateway::class, response: 502),
        new OA\Response(ref: ServiceUnavailable::class, response: 503),
        new OA\Response(ref: GatewayTimeout::class, response: 504),
    ],
)]
final readonly class AcceptEventAction
{
    public function __construct(
        private XmlBody $body,
        private OrderPaidReader $reader,
        private CommandBus $bus,
        private JsonResponder $json,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $event = $this->reader->read($this->body->read($request));
        $this->bus->handle(new PublishOrderPaid\Command($event, Uuid::v7()));

        return $this->json->respond(EventResponse::fromEvent($event), 202);
    }
}
