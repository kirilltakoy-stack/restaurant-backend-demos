<?php

declare(strict_types=1);

namespace App\Infrastructure\Demo\Repository;

use App\Demo\Model\Run\Run;
use App\Demo\Model\Run\StepRecord;
use App\Demo\Repository\RunRepository;
use App\Infrastructure\Persistence\DatabaseTime;
use App\Infrastructure\RabbitMq\RoutingKey;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Override;

final readonly class DbalRunRepository implements RunRepository
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function add(Run $run): void
    {
        $this->connection->transactional(function () use ($run): void {
            $this->connection->insert('demo_runs', [
                'id' => $run->id->toRfc4122(),
                'event_id' => $run->eventId->toRfc4122(),
                'scenario' => $run->scenario->value,
                'created_at' => DatabaseTime::format($run->createdAt),
            ]);
            foreach ($run->publicationIds as $publicationId) {
                $this->connection->insert('demo_publications', [
                    'id' => $publicationId->toRfc4122(),
                    'run_id' => $run->id->toRfc4122(),
                    'event' => RoutingKey::OrderPaid->value,
                    'message_id' => $publicationId->toRfc4122(),
                    'number' => $run->publicationNumber($publicationId),
                ]);
            }
        });
    }

    #[Override]
    public function addStep(StepRecord $record): void
    {
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO demo_steps (publication_id, step, delivery, redelivered, reason, created_at)
                SELECT id, CAST(:step AS varchar), CAST(:delivery AS integer), CAST(:redelivered AS boolean), CAST(:reason AS varchar), CAST(:at AS timestamptz)
                FROM demo_publications
                WHERE id = :publication_id
                ON CONFLICT (publication_id) WHERE step = 'dead_lettered' DO NOTHING
                SQL,
            [
                'step' => $record->step->value,
                'delivery' => $record->delivery,
                'redelivered' => $record->redelivered,
                'reason' => $record->reason?->value,
                'at' => DatabaseTime::format($record->at),
                'publication_id' => $record->publicationId->toRfc4122(),
            ],
            ['redelivered' => ParameterType::BOOLEAN],
        );
    }
}
