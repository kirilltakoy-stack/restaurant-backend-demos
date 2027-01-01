<?php

declare(strict_types=1);

use App\Demo\CashRegister\CashRegister;
use App\Demo\Fetcher\RunFetcher;
use App\Demo\Journal\RunJournal;
use App\Demo\Repository\RunRepository;
use App\Demo\Sender\FaultySender;
use App\Infrastructure\Demo\CashRegister\XmlCashRegister;
use App\Infrastructure\Demo\Fetcher\DbalRunFetcher;
use App\Infrastructure\Demo\Outbox\InterruptedEventPublisher;
use App\Infrastructure\Demo\Outbox\OutboxPublications;
use App\Infrastructure\Demo\Repository\DbalRunRepository;
use App\Infrastructure\Demo\Sender\RabbitMqFaultySender;
use App\Infrastructure\Payment\Outbox\RabbitMqEventPublisher;
use App\Infrastructure\Payment\Publisher\RabbitMqOrderPaidPublisher;
use App\Infrastructure\Persistence\DatabaseProbe;
use App\Infrastructure\RabbitMq\RoutingKey;
use App\Payment\Command\PublishOrderPaid;

// Порты предметной области и их реализации.
return [
    // Тот же издатель, но со своим ключом: отклонённые сообщения демонстрации уходят в отдельную DLQ.
    'demo.order_paid_publisher' => DI\autowire(RabbitMqOrderPaidPublisher::class)
        ->constructorParameter('routingKey', RoutingKey::OrderPaidDemo),
    CashRegister::class => DI\autowire(XmlCashRegister::class)->constructorParameter(
        'publish',
        DI\autowire(PublishOrderPaid\Handler::class)
            ->constructorParameter('publisher', DI\get('demo.order_paid_publisher')),
    ),
    'demo.database' => DI\autowire(DatabaseProbe::class)->constructorParameter('connection', DI\get('demo.connection')),
    OutboxPublications::class => DI\autowire()->constructorParameter('connection', DI\get('demo.connection')),
    InterruptedEventPublisher::class => DI\autowire()
        ->constructorParameter('publisher', DI\get(RabbitMqEventPublisher::class))
        ->constructorParameter('demoDatabase', DI\get('demo.database'))
        ->constructorParameter('journal', DI\autowire(RunJournal::class)->constructorParameter(
            'runs',
            DI\autowire(DbalRunRepository::class)->constructorParameter('connection', DI\get('demo.connection')),
        )),
    FaultySender::class => DI\get(RabbitMqFaultySender::class),
    RunFetcher::class => DI\get(DbalRunFetcher::class),
    RunRepository::class => DI\get(DbalRunRepository::class),
];
