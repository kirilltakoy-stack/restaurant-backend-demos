<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;

return [
    DependencyFactory::class => static fn (Connection $connection): DependencyFactory => DependencyFactory::fromConnection(
        new ConfigurationArray([
            'migrations_paths' => ['App\Infrastructure\Persistence\Migration' => dirname(__DIR__, 2) . '/src/Infrastructure/Persistence/Migration'],
            // При ошибке следующей миграции уже применённые версии сохраняются.
            'all_or_nothing' => false,
        ]),
        new ExistingConnection($connection),
    ),
];
