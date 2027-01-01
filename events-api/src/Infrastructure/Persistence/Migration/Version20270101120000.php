<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20270101120000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Права роли очистки';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        // Роль есть только в публичном окружении, там её создают до миграций.
        // Публикации, шаги и отметки о сбоях удаляет каскад, права на удаление для них не нужны.
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'events_cleaner') THEN
                    GRANT SELECT, DELETE ON demo_runs, payments, outbox, loyalty_accruals TO events_cleaner;
                    GRANT SELECT ON demo_publications, demo_steps TO events_cleaner;
                END IF;
            END
            $$
            SQL);
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'events_cleaner') THEN
                    REVOKE SELECT, DELETE ON demo_runs, payments, outbox, loyalty_accruals FROM events_cleaner;
                    REVOKE SELECT ON demo_publications, demo_steps FROM events_cleaner;
                END IF;
            END
            $$
            SQL);
    }
}
