<?php

declare(strict_types=1);

use App\Infrastructure\Demo\Outbox\InterruptedEventPublisher;
use App\Infrastructure\Payment\Notification\XmlOrderPaidReader;
use App\Infrastructure\Payment\Outbox\DbalOutbox;
use App\Infrastructure\Payment\Outbox\EventPublisher;
use App\Infrastructure\Payment\Publisher\RabbitMqOrderPaidPublisher;
use App\Infrastructure\Payment\Repository\DbalPaymentRepository;
use App\Infrastructure\RabbitMq\RoutingKey;
use App\Payment\Notification\OrderPaidReader;
use App\Payment\Outbox\Outbox;
use App\Payment\Publisher\OrderPaidPublisher;
use App\Payment\Repository\PaymentRepository;

// Порты предметной области и их реализации.
return [
    OrderPaidReader::class => DI\get(XmlOrderPaidReader::class),
    OrderPaidPublisher::class => DI\autowire(RabbitMqOrderPaidPublisher::class)
        ->constructorParameter('routingKey', RoutingKey::OrderPaid),
    Outbox::class => DI\get(DbalOutbox::class),
    // Обычные события он передаёт RabbitMqEventPublisher.
    EventPublisher::class => DI\get(InterruptedEventPublisher::class),
    PaymentRepository::class => DI\get(DbalPaymentRepository::class),
];
