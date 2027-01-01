<?php

declare(strict_types=1);

use Rector\CodeQuality\Rector\Class_\InlineConstructorDefaultToPropertyRector;
use Rector\CodeQuality\Rector\Concat\DirnameDirConcatStringToDirectStringPathRector;
use Rector\Config\RectorConfig;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/config',
        __DIR__ . '/public',
        __DIR__ . '/bin',
        __DIR__ . '/tests',
    ])
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        doctrineCodeQuality: true,
    )
    ->withSkip([
        // Начальное состояние сущности задаём при создании в конструкторе.
        InlineConstructorDefaultToPropertyRector::class,
        // В доменной модели свойства и их ORM-разметку читаем отдельно от инициализации.
        ClassPropertyAssignToConstructorPromotionRector::class => [__DIR__ . '/src/*/Model/*'],
        DirnameDirConcatStringToDirectStringPathRector::class,
    ]);
