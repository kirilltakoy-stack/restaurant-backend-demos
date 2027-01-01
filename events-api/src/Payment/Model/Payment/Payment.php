<?php

declare(strict_types=1);

namespace App\Payment\Model\Payment;

use App\Payment\Model\Payment\ValueObject\Money;
use App\Payment\Model\Payment\ValueObject\OrderNumber;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Зарегистрированная оплата. Её определяет событие кассы: одно событие — одна запись.
 */
final readonly class Payment
{
    public function __construct(
        public Uuid $eventId,
        public OrderNumber $orderNumber,
        public Money $amount,
        public DateTimeImmutable $occurredAt,
        public DateTimeImmutable $createdAt,
        public ?Uuid $guestId = null,
    ) {
    }

    /**
     * Время регистрации не сравниваем: при повторной доставке оно всегда другое.
     */
    public function hasSameDetails(self $other): bool
    {
        // Объекты сравниваются по значению, даты — по моменту времени независимо от часового пояса.
        return $this->eventId->equals($other->eventId)
            && $this->orderNumber == $other->orderNumber
            && $this->amount == $other->amount
            && $this->occurredAt == $other->occurredAt
            && $this->guestId?->toRfc4122() === $other->guestId?->toRfc4122();
    }
}
