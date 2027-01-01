<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Override;

final class Version20261228221124 extends AbstractMigration
{
    #[Override]
    public function getDescription(): string
    {
        return 'Create restaurant tables and reservations with overlap protection';
    }

    #[Override]
    public function up(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        // Таблицы мигратора сразу доступны приложению. История миграций создана раньше и остаётся закрытой.
        $this->addSql('ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO booking_app');

        $this->addSql('CREATE TABLE reservations (id UUID NOT NULL, run_id UUID NOT NULL, request_id UUID DEFAULT NULL, channel VARCHAR(255) NOT NULL, status VARCHAR(255) NOT NULL, starts_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, ends_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, restaurant_id INT NOT NULL, table_id INT NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX reservations_run_request_unique ON reservations (run_id, request_id)');
        $this->addSql('CREATE INDEX IDX_4DA239B1E7706EECFF285C ON reservations (restaurant_id, table_id)');
        $this->addSql('CREATE TABLE restaurant_tables (restaurant_id INT NOT NULL, table_id INT NOT NULL, PRIMARY KEY (restaurant_id, table_id))');
        $this->addSql('ALTER TABLE reservations ADD CONSTRAINT FK_4DA239B1E7706EECFF285C FOREIGN KEY (restaurant_id, table_id) REFERENCES restaurant_tables (restaurant_id, table_id) NOT DEFERRABLE');

        // Дальше то, чего нет в разметке Doctrine. Меняется вручную: migrations:diff этого не видит.
        // При поиске свободных столов известен интервал, а конкретный стол ещё не выбран, поэтому он последний.
        $this->addSql(<<<'SQL'
            ALTER TABLE reservations
                ADD CONSTRAINT reservations_valid_interval CHECK (ends_at > starts_at),
                ADD CONSTRAINT reservations_valid_status CHECK (status IN ('active', 'cancelled')),
                ADD CONSTRAINT reservations_valid_channel CHECK (channel IN ('web', 'app')),
                ADD CONSTRAINT no_overlapping_reservations EXCLUDE USING gist (
                    run_id WITH =,
                    restaurant_id WITH =,
                    tstzrange(starts_at, ends_at, '[)') WITH &&,
                    table_id WITH =
                ) WHERE (status = 'active')
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE restaurant_tables
                ADD CONSTRAINT restaurant_tables_restaurant_id_positive CHECK (restaurant_id > 0),
                ADD CONSTRAINT restaurant_tables_table_id_positive CHECK (table_id > 0)
            SQL);
        // Вымышленный зал для локальной демонстрации.
        $this->addSql('INSERT INTO restaurant_tables (restaurant_id, table_id) VALUES (1, 1), (1, 2), (1, 3)');
    }

    #[Override]
    public function down(Schema $schema): void
    {
        $this->addSql("SET LOCAL lock_timeout = '3s'");
        $this->addSql('ALTER TABLE reservations DROP CONSTRAINT FK_4DA239B1E7706EECFF285C');
        $this->addSql('DROP TABLE reservations');
        $this->addSql('DROP TABLE restaurant_tables');
        $this->addSql('ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE SELECT, INSERT, UPDATE, DELETE ON TABLES FROM booking_app');
    }
}
