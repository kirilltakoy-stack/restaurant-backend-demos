<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Outbox;

use App\Infrastructure\Persistence\DatabaseTime;
use App\Payment\Exception\EventNotPublished;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Отправляет сохранённые события в RabbitMQ.
 *
 * Если после публикации не удалось сохранить отметку, событие уйдёт ещё раз с тем же идентификатором.
 * Повтор отсекает получатель.
 */
final readonly class OutboxSender
{
    public function __construct(
        private Connection $connection,
        private EventPublisher $publisher,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return bool false, если свободных событий нет
     * @throws EventNotPublished
     */
    public function sendNext(): bool
    {
        // Блокировка строки держится до отметки. Если процесс упадёт, PostgreSQL снимет её сам.
        return $this->connection->transactional(function (): bool {
            $event = $this->lockNext();
            if (!$event instanceof UnsentEvent) {
                return false;
            }

            $this->publisher->publish($event);
            $this->connection->update('outbox', ['sent_at' => DatabaseTime::format($this->clock->now())], ['id' => $event->id->toRfc4122()]);

            return true;
        });
    }

    private function lockNext(): ?UnsentEvent
    {
        /** @var array{id: string, type: string, payload: string}|false $row */
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT id, type, payload FROM outbox
                WHERE sent_at IS NULL
                ORDER BY created_at, id
                LIMIT 1
                FOR UPDATE SKIP LOCKED
                SQL,
        );

        return $row === false ? null : new UnsentEvent(Uuid::fromString($row['id']), $row['type'], $row['payload']);
    }
}
