<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261230220000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Отметка об отправке исходящих событий';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        // Само событие приложение изменить не может. Этого же права достаточно для SELECT ... FOR UPDATE.
        $this->addSql('GRANT UPDATE (sent_at) ON outbox TO events_app');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql('REVOKE UPDATE (sent_at) ON outbox FROM events_app');
    }
}
