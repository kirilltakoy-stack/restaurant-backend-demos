<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Shared\Health\Dependency;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Override;

/**
 * Отличает недоступную базу от ошибки одного запроса.
 */
final readonly class DatabaseProbe implements Dependency
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function name(): string
    {
        return 'database';
    }

    /**
     * Сохраняет рабочее соединение, а оборванное заменяет новым.
     *
     * @return bool false, если база недоступна
     */
    public function reconnectIfLost(): bool
    {
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (Exception) {
            return $this->isAvailable();
        }
    }

    /**
     * Проверяет базу через новое соединение: прежнее после сбоя могло остаться оборванным.
     */
    #[Override]
    public function isAvailable(): bool
    {
        $this->connection->close();
        try {
            $this->connection->executeQuery('SELECT 1');

            return true;
        } catch (Exception) {
            $this->connection->close();

            return false;
        }
    }
}
