<?php

declare(strict_types=1);

namespace App\Infrastructure\Demo\Outbox;

use App\Demo\Model\Run\Scenario;
use App\Infrastructure\Payment\Outbox\UnsentEvent;
use App\Infrastructure\Persistence\DatabaseTime;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Хранит попытки публикации события об оплате. Нужно отдельное соединение: откат издателя не должен их стереть.
 */
final readonly class OutboxPublications
{
    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    /**
     * @return ?Uuid идентификатор новой попытки или null, если событие не относится к сценарию со сбоем издателя
     */
    public function start(UnsentEvent $event): ?Uuid
    {
        $id = Uuid::v7();
        // Строку outbox держит один издатель, поэтому номера одного события не пересекаются.
        $inserted = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO demo_publications (id, run_id, event, message_id, number)
                SELECT CAST(:id AS uuid), r.id, CAST(:event AS varchar), CAST(:message_id AS uuid),
                    1 + (SELECT count(*) FROM demo_publications p WHERE p.run_id = r.id AND p.event = :event)
                FROM demo_runs r
                WHERE r.event_id = CAST(CAST(:payload AS jsonb)->>'paymentId' AS uuid) AND r.scenario = :scenario
                SQL,
            [
                'id' => $id->toRfc4122(),
                'event' => $event->type,
                'message_id' => $event->id->toRfc4122(),
                'payload' => $event->payload,
                'scenario' => Scenario::FailureAfterPublish->value,
            ],
        );

        return $inserted === 1 ? $id : null;
    }

    /**
     * Разрешает сбой один раз за запуск.
     *
     * @return bool false, если сбой в этом запуске уже был
     */
    public function claimFailure(Uuid $publicationId): bool
    {
        return $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO demo_failures (run_id, created_at)
                SELECT run_id, CAST(:at AS timestamptz) FROM demo_publications WHERE id = :id
                ON CONFLICT (run_id) DO NOTHING
                SQL,
            ['id' => $publicationId->toRfc4122(), 'at' => DatabaseTime::format($this->clock->now())],
        ) === 1;
    }

    /**
     * Обрывает чужое соединение с базой и ждёт, пока оно закроется.
     */
    public function terminate(int $backendPid): bool
    {
        return (bool) $this->connection->fetchOne('SELECT pg_terminate_backend(:pid, 2000)', ['pid' => $backendPid]);
    }
}
