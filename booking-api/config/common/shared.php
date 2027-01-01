<?php

declare(strict_types=1);

use App\Infrastructure\Clock\SystemClock;
use App\Infrastructure\Persistence\Doctrine\DoctrineTransaction;
use App\Shared\Transaction\Transaction;
use Psr\Clock\ClockInterface;

// Общие для всех модулей порты и их реализации.
return [
    ClockInterface::class => DI\get(SystemClock::class),
    Transaction::class => DI\get(DoctrineTransaction::class),
    DoctrineTransaction::class => DI\autowire()
        ->constructorParameter('errorTranslators', DI\get('database.error_translators')),
    // Модуль добавляет сюда свои переводчики через DI\add().
    'database.error_translators' => [],
];
