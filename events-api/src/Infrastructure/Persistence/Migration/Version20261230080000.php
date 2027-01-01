<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261230080000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Оплаты и журнал демонстрации';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        // Первичный ключ по событию не даёт записать одну оплату дважды, даже при одновременной обработке.
        $this->addSql(<<<'SQL'
            CREATE TABLE payments (
                event_id UUID PRIMARY KEY,
                order_number BIGINT NOT NULL CHECK (order_number > 0),
                amount BIGINT NOT NULL CHECK (amount > 0),
                currency VARCHAR(3) NOT NULL,
                occurred_at TIMESTAMPTZ NOT NULL,
                created_at TIMESTAMPTZ NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE demo_runs (
                id UUID PRIMARY KEY,
                event_id UUID NOT NULL UNIQUE,
                scenario VARCHAR(32) NOT NULL,
                created_at TIMESTAMPTZ NOT NULL
            )
            SQL);
        $this->addSql(<<<'SQL'
            CREATE TABLE demo_steps (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                run_id UUID NOT NULL REFERENCES demo_runs (id) ON DELETE CASCADE,
                step VARCHAR(32) NOT NULL,
                delivery INTEGER NOT NULL CHECK (delivery >= 0),
                redelivered BOOLEAN NOT NULL,
                created_at TIMESTAMPTZ NOT NULL
            )
            SQL);
        $this->addSql('CREATE INDEX demo_steps_run ON demo_steps (run_id)');
        // Приложение только добавляет и читает записи.
        $this->addSql('GRANT SELECT, INSERT ON payments, demo_runs, demo_steps TO events_app');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('DROP TABLE demo_steps, demo_runs, payments');
    }
}
