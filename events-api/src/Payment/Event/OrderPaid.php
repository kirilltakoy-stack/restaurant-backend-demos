<?php

declare(strict_types=1);

namespace App\Payment\Event;

use App\Payment\Model\Payment\ValueObject\Money;
use App\Payment\Model\Payment\ValueObject\OrderNumber;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Касса сообщила об оплате заказа.
 */
final readonly class OrderPaid
{
    public function __construct(
        public Uuid $eventId,
        public OrderNumber $orderNumber,
        public Money $amount,
        public DateTimeImmutable $occurredAt,
        // Касса знает гостя не всегда.
        public ?Uuid $guestId = null,
    ) {
    }
}
