<?php

declare(strict_types=1);

use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManagerInterface;

return [
    DependencyFactory::class => static function (EntityManagerInterface $entityManager): DependencyFactory {
        return DependencyFactory::fromEntityManager(
            new ConfigurationArray([
                'migrations_paths' => ['App\Infrastructure\Persistence\Migration' => dirname(__DIR__, 2) . '/src/Infrastructure/Persistence/Migration'],
                // При ошибке следующей миграции уже применённые версии сохраняются.
                'all_or_nothing' => false,
                'custom_template' => dirname(__DIR__) . '/migration.tpl',
            ]),
            new ExistingEntityManager($entityManager),
        );
    },
];
