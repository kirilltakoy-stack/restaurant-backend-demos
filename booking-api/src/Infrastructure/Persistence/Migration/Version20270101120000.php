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
        return 'Allow the cleaner role to delete expired reservations';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        // Роль есть только в публичном окружении, там её создают до миграций.
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'booking_cleaner') THEN
                    GRANT SELECT, DELETE ON reservations TO booking_cleaner;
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
                IF EXISTS (SELECT FROM pg_roles WHERE rolname = 'booking_cleaner') THEN
                    REVOKE SELECT, DELETE ON reservations FROM booking_cleaner;
                END IF;
            END
            $$
            SQL);
    }
}
