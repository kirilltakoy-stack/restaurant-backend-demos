<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261230120000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Несколько публикаций в одном запуске демонстрации';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql(<<<'SQL'
            CREATE TABLE demo_publications (
                id UUID PRIMARY KEY,
                run_id UUID NOT NULL REFERENCES demo_runs (id) ON DELETE CASCADE,
                number INTEGER NOT NULL CHECK (number > 0),
                UNIQUE (run_id, number)
            )
            SQL);
        $this->addSql('GRANT SELECT, INSERT ON demo_publications TO events_app');
        // Раньше message_id совпадал с ID события, поэтому прежние сообщения тоже найдут свою публикацию.
        $this->addSql('INSERT INTO demo_publications (id, run_id, number) SELECT event_id, id, 1 FROM demo_runs');

        $this->addSql('ALTER TABLE demo_steps ADD publication_id UUID REFERENCES demo_publications (id) ON DELETE CASCADE');
        $this->addSql('UPDATE demo_steps SET publication_id = p.id FROM demo_publications p WHERE p.run_id = demo_steps.run_id');
        $this->addSql('ALTER TABLE demo_steps ALTER publication_id SET NOT NULL, DROP run_id');
        $this->addSql('CREATE INDEX demo_steps_publication ON demo_steps (publication_id)');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('ALTER TABLE demo_steps ADD run_id UUID REFERENCES demo_runs (id) ON DELETE CASCADE');
        $this->addSql('UPDATE demo_steps SET run_id = p.run_id FROM demo_publications p WHERE p.id = demo_steps.publication_id');
        $this->addSql('ALTER TABLE demo_steps ALTER run_id SET NOT NULL, DROP publication_id');
        $this->addSql('CREATE INDEX demo_steps_run ON demo_steps (run_id)');
        $this->addSql('DROP TABLE demo_publications');
    }
}
