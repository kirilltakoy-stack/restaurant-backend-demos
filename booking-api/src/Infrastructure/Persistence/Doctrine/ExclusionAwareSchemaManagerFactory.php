<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\SchemaManagerFactory;
use LogicException;
use Override;

final class ExclusionAwareSchemaManagerFactory implements SchemaManagerFactory
{
    #[Override]
    public function createSchemaManager(Connection $connection): ExclusionAwareSchemaManager
    {
        $platform = $connection->getDatabasePlatform();
        if (!$platform instanceof PostgreSQLPlatform) {
            throw new LogicException('Only PostgreSQL is supported.');
        }

        return new ExclusionAwareSchemaManager($connection, $platform);
    }
}
