<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

enum RoutingKey: string
{
    case OrderPaid = 'order.paid';
    // Ведёт в ту же очередь payments, но отклонённые сообщения попадут в отдельную DLQ.
    case OrderPaidDemo = 'order.paid.demo';
    case PaymentRegistered = 'payment.registered';

    public function exchange(): string
    {
        return $this === self::PaymentRegistered ? 'payments.events' : 'orders';
    }

    /**
     * Тип сообщения. От того, демонстрация это или нет, он не зависит.
     */
    public function messageType(): string
    {
        return $this === self::OrderPaidDemo ? self::OrderPaid->value : $this->value;
    }
}
