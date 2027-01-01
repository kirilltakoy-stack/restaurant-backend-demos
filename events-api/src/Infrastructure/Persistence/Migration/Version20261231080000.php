<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261231080000 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Начисления баллов';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        // Первичный ключ по оплате не даёт начислить баллы дважды. Внешнего ключа нет: модуль знает только событие.
        $this->addSql(<<<'SQL'
            CREATE TABLE loyalty_accruals (
                payment_id UUID PRIMARY KEY,
                guest_id UUID NOT NULL,
                amount BIGINT NOT NULL CHECK (amount > 0),
                currency VARCHAR(3) NOT NULL,
                points BIGINT NOT NULL CHECK (points >= 0),
                created_at TIMESTAMPTZ NOT NULL
            )
            SQL);
        $this->addSql('GRANT SELECT, INSERT ON loyalty_accruals TO events_app');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE loyalty_accruals');
    }
}
