<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261229113818 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Add creation and update times to reservations';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        // Настоящее время создания прежних броней неизвестно, им достаётся время миграции. Дальше его передаёт приложение.
        $this->addSql('ALTER TABLE reservations ADD created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, ADD updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE reservations ALTER created_at DROP DEFAULT');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('ALTER TABLE reservations DROP created_at, DROP updated_at');
    }
}
