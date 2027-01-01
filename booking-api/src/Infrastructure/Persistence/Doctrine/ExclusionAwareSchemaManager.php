<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Override;

/**
 * Скрывает индексы ограничений EXCLUDE. Doctrine принимает их за обычные, а описать в разметке не может,
 * поэтому migrations:diff каждый раз предлагал бы их удалить.
 */
final class ExclusionAwareSchemaManager extends PostgreSQLSchemaManager
{
    #[Override]
    protected function fetchIndexColumns(string $databaseName, ?string $tableName = null): array
    {
        $exclusions = $this->connection->fetchAllNumeric(<<<'SQL'
            SELECT quote_ident(n.nspname), quote_ident(i.relname)
            FROM pg_constraint c
                JOIN pg_class i ON i.oid = c.conindid
                JOIN pg_namespace n ON n.oid = i.relnamespace
            WHERE c.contype = 'x'
            SQL);

        return array_values(array_filter(
            parent::fetchIndexColumns($databaseName, $tableName),
            static fn (array $row): bool => !in_array([$row['schema_name'] ?? null, $row['relname'] ?? null], $exclusions, true),
        ));
    }
}
