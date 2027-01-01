<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261230200000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Гость в оплате и исходящие события';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('ALTER TABLE payments ADD guest_id UUID');
        // Для уже записанных оплат события не создаём: они были зарегистрированы до появления получателей.
        $this->addSql(<<<'SQL'
            CREATE TABLE outbox (
                id UUID PRIMARY KEY,
                type VARCHAR(64) NOT NULL,
                payload JSONB NOT NULL,
                created_at TIMESTAMPTZ NOT NULL,
                sent_at TIMESTAMPTZ
            )
            SQL);
        $this->addSql('CREATE INDEX outbox_unsent ON outbox (created_at, id) WHERE sent_at IS NULL');
        $this->addSql('GRANT SELECT, INSERT ON outbox TO events_app');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('DROP TABLE outbox');
        $this->addSql('ALTER TABLE payments DROP guest_id');
    }
}
