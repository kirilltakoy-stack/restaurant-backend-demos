<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

use App\Infrastructure\Payment\EventTime;
use App\Infrastructure\Payment\EventUuid;
use App\Payment\Event\OrderPaid;
use App\Payment\Exception\InvalidPayment;
use App\Payment\Model\Payment\ValueObject\Currency;
use App\Payment\Model\Payment\ValueObject\Money;
use App\Payment\Model\Payment\ValueObject\OrderNumber;
use DateTimeImmutable;
use JsonException;
use Symfony\Component\Uid\Uuid;

/**
 * Контракт сообщения order.paid. Формат записи и чтения описан в одном месте.
 */
final readonly class OrderPaidJson
{
    public function encode(OrderPaid $event): string
    {
        return json_encode([
            'eventId' => $event->eventId->toRfc4122(),
            'orderNumber' => $event->orderNumber->value,
            'amount' => $event->amount->amount,
            'currency' => $event->amount->currency->value,
            'occurredAt' => $event->occurredAt->format(DATE_ATOM),
            // Без гостя сообщение остаётся таким же, как до появления этого поля.
            ...($event->guestId instanceof Uuid ? ['guestId' => $event->guestId->toRfc4122()] : []),
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @throws InvalidMessage
     */
    public function decode(string $json): OrderPaid
    {
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidMessage('Message is not valid JSON.', previous: $exception);
        }
        if (!is_array($data)) {
            throw new InvalidMessage('Message is not a JSON object.');
        }

        $eventId = $data['eventId'] ?? null;
        $eventId = is_string($eventId) ? EventUuid::parse($eventId) : null;
        if (!$eventId instanceof Uuid) {
            throw new InvalidMessage('Invalid eventId.');
        }
        $orderNumber = $data['orderNumber'] ?? null;
        if (!is_int($orderNumber)) {
            throw new InvalidMessage('Invalid orderNumber.');
        }
        $amount = $data['amount'] ?? null;
        if (!is_int($amount)) {
            throw new InvalidMessage('Invalid amount.');
        }
        $currency = $data['currency'] ?? null;
        $currency = is_string($currency) ? Currency::tryFrom($currency) : null;
        if ($currency === null) {
            throw new InvalidMessage('Invalid currency.');
        }
        $occurredAt = $data['occurredAt'] ?? null;
        $occurredAt = is_string($occurredAt) ? EventTime::parse($occurredAt) : null;
        if (!$occurredAt instanceof DateTimeImmutable) {
            throw new InvalidMessage('Invalid occurredAt.');
        }
        // Отсутствие поля и явный null означают одно и то же: гость неизвестен.
        $guestId = $data['guestId'] ?? null;
        if ($guestId !== null) {
            $guestId = is_string($guestId) ? EventUuid::parse($guestId) : null;
            if (!$guestId instanceof Uuid) {
                throw new InvalidMessage('Invalid guestId.');
            }
        }

        try {
            return new OrderPaid(
                eventId: $eventId,
                orderNumber: new OrderNumber($orderNumber),
                amount: new Money($amount, $currency),
                occurredAt: $occurredAt,
                guestId: $guestId,
            );
        } catch (InvalidPayment $exception) {
            throw new InvalidMessage('Value is out of range.', previous: $exception);
        }
    }
}
