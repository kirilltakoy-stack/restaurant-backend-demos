<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261230160000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Причины отказов и попадание в DLQ';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('ALTER TABLE demo_steps ADD reason VARCHAR(32)');
        // Сообщение из DLQ тоже может прийти повторно, но попадает оно туда один раз.
        $this->addSql("CREATE UNIQUE INDEX demo_steps_dead_lettered ON demo_steps (publication_id) WHERE step = 'dead_lettered'");
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('DROP INDEX demo_steps_dead_lettered');
        $this->addSql('ALTER TABLE demo_steps DROP reason');
    }
}
