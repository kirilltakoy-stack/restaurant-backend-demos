<?php

declare(strict_types=1);

use App\UI\Amqp\Demo\DeadLetterListener;
use App\UI\Amqp\OrderPaidListener;
use App\UI\Amqp\PaymentRegisteredListener;
use App\UI\Amqp\QueueSubscription;
use App\UI\Console\AccruePointsCommand;
use App\UI\Console\ConsumePaymentsCommand;
use App\UI\Console\RecordDeadLettersCommand;

// Какую очередь читает каждая команда и кто обрабатывает сообщения.
return [
    ConsumePaymentsCommand::class => DI\autowire()->constructorParameter(
        'subscription',
        DI\autowire(QueueSubscription::class)
            ->constructorParameter('queue', 'payments')
            ->constructorParameter('listener', DI\get(OrderPaidListener::class)),
    ),
    AccruePointsCommand::class => DI\autowire()->constructorParameter(
        'subscription',
        DI\autowire(QueueSubscription::class)
            ->constructorParameter('queue', 'loyalty')
            ->constructorParameter('listener', DI\get(PaymentRegisteredListener::class)),
    ),
    RecordDeadLettersCommand::class => DI\autowire()->constructorParameter(
        'subscription',
        DI\autowire(QueueSubscription::class)
            ->constructorParameter('queue', 'payments.demo.dlq')
            ->constructorParameter('listener', DI\get(DeadLetterListener::class)),
    ),
];
