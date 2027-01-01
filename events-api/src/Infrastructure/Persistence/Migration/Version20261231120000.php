<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261231120000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Публикации события об оплате в журнале демонстрации';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        // Повторные публикации одного события различаются по id, а message_id у них общий.
        $this->addSql('ALTER TABLE demo_publications ADD event VARCHAR(32), ADD message_id UUID');
        $this->addSql("UPDATE demo_publications SET event = 'order.paid', message_id = id");
        $this->addSql('ALTER TABLE demo_publications ALTER event SET NOT NULL, ALTER message_id SET NOT NULL');
        $this->addSql('ALTER TABLE demo_publications DROP CONSTRAINT demo_publications_run_id_number_key, ADD UNIQUE (run_id, event, number)');
        // Первичный ключ разрешает один сбой на запуск, сколько бы издателей ни работало.
        $this->addSql(<<<'SQL'
            CREATE TABLE demo_failures (
                run_id UUID PRIMARY KEY REFERENCES demo_runs (id) ON DELETE CASCADE,
                created_at TIMESTAMPTZ NOT NULL
            )
            SQL);
        $this->addSql('GRANT SELECT, INSERT ON demo_failures TO events_app');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('DROP TABLE demo_failures');
        // Прежний код не знает этого сценария.
        $this->addSql("DELETE FROM demo_runs WHERE scenario = 'failure_after_publish'");
        $this->addSql('ALTER TABLE demo_publications DROP CONSTRAINT demo_publications_run_id_event_number_key, ADD UNIQUE (run_id, number)');
        $this->addSql('ALTER TABLE demo_publications DROP event, DROP message_id');
    }
}
