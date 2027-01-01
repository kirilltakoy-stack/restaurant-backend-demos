<?php

declare(strict_types=1);

use App\Infrastructure\Clock\SystemClock;
use App\Infrastructure\Persistence\DatabaseProbe;
use App\Infrastructure\Persistence\DbalTransaction;
use App\Infrastructure\RabbitMq\BrokerProbe;
use App\Shared\Transaction\Transaction;
use App\UI\Http\Action\HealthAction;
use Psr\Clock\ClockInterface;

// Общие для всех модулей порты и их реализации.
return [
    ClockInterface::class => DI\get(SystemClock::class),
    Transaction::class => DI\get(DbalTransaction::class),
    HealthAction::class => DI\autowire()
        ->constructorParameter('dependencies', [DI\get(DatabaseProbe::class), DI\get(BrokerProbe::class)]),
];
