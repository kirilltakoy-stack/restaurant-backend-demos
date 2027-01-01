<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Outbox;

use App\Payment\Event\PaymentRegistered;
use Symfony\Component\Uid\Uuid;

/**
 * Контракт сообщения payment.registered.
 */
final readonly class PaymentRegisteredJson
{
    public function encode(PaymentRegistered $event): string
    {
        $payment = $event->payment;

        return json_encode([
            'eventId' => $event->id->toRfc4122(),
            // Оплату определяет событие кассы, поэтому его идентификатор служит идентификатором оплаты.
            'paymentId' => $payment->eventId->toRfc4122(),
            'orderNumber' => $payment->orderNumber->value,
            'amount' => $payment->amount->amount,
            'currency' => $payment->amount->currency->value,
            'occurredAt' => $payment->occurredAt->format(DATE_ATOM),
            ...($payment->guestId instanceof Uuid ? ['guestId' => $payment->guestId->toRfc4122()] : []),
        ], JSON_THROW_ON_ERROR);
    }
}
