<?php

declare(strict_types=1);

namespace App\Infrastructure\Demo\Fetcher;

use App\Demo\Fetcher\RunFetcher;
use App\Demo\Model\Run\FailureReason;
use App\Demo\Model\Run\History;
use App\Demo\Model\Run\LoyaltyResult;
use App\Demo\Model\Run\Run;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Step;
use App\Demo\Model\Run\StepRecord;
use App\Infrastructure\Persistence\DatabaseTime;
use App\Infrastructure\RabbitMq\RoutingKey;
use Doctrine\DBAL\Connection;
use Override;
use Symfony\Component\Uid\Uuid;

final readonly class DbalRunFetcher implements RunFetcher
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function findScenario(Uuid $publicationId): ?Scenario
    {
        /** @var string|false $scenario */
        $scenario = $this->connection->fetchOne(
            'SELECT r.scenario FROM demo_runs r JOIN demo_publications p ON p.run_id = r.id WHERE p.id = :publication_id',
            ['publication_id' => $publicationId->toRfc4122()],
        );

        return $scenario === false ? null : Scenario::from($scenario);
    }

    #[Override]
    public function findHistory(Uuid $id): ?History
    {
        /** @var array{event_id: string, scenario: string, created_at: string}|false $run */
        $run = $this->connection->fetchAssociative(
            'SELECT event_id, scenario, created_at FROM demo_runs WHERE id = :id',
            ['id' => $id->toRfc4122()],
        );
        if ($run === false) {
            return null;
        }

        // Журнал читаем первым: у каждого шага уже есть публикация, а у завершённого запуска — оплата и начисление.
        /** @var list<array{publication_id: string, step: string, delivery: int, redelivered: bool, reason: ?string, created_at: string}> $steps */
        $steps = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT s.publication_id, s.step, s.delivery, s.redelivered, s.reason, s.created_at
                FROM demo_steps s
                JOIN demo_publications p ON p.id = s.publication_id
                WHERE p.run_id = :id
                ORDER BY s.id
                SQL,
            ['id' => $id->toRfc4122()],
        );
        /** @var list<array{id: string, event: string}> $publications */
        $publications = $this->connection->fetchAllAssociative(
            'SELECT id, event FROM demo_publications WHERE run_id = :id ORDER BY number',
            ['id' => $id->toRfc4122()],
        );
        $incoming = array_filter($publications, static fn (array $row): bool => $row['event'] === RoutingKey::OrderPaid->value);
        $outgoing = array_filter($publications, static fn (array $row): bool => $row['event'] === RoutingKey::PaymentRegistered->value);
        $scenario = Scenario::from($run['scenario']);
        /** @var int $payments */
        $payments = $this->connection->fetchOne(
            'SELECT count(*) FROM payments WHERE event_id = :event_id',
            ['event_id' => $run['event_id']],
        );

        return new History(
            run: new Run(
                id: $id,
                eventId: Uuid::fromString($run['event_id']),
                scenario: $scenario,
                createdAt: DatabaseTime::parse($run['created_at']),
                publicationIds: array_map(Uuid::fromString(...), array_column($incoming, 'id')),
            ),
            steps: array_map(static fn (array $step): StepRecord => new StepRecord(
                publicationId: Uuid::fromString($step['publication_id']),
                step: Step::from($step['step']),
                delivery: $step['delivery'],
                redelivered: $step['redelivered'],
                at: DatabaseTime::parse($step['created_at']),
                reason: $step['reason'] === null ? null : FailureReason::from($step['reason']),
            ), $steps),
            payments: $payments,
            loyalty: $scenario->tracksLoyalty() ? $this->findLoyalty($run['event_id'], array_values($outgoing)) : null,
        );
    }

    /** @param list<array{id: string, event: string}> $publications */
    private function findLoyalty(string $paymentId, array $publications): LoyaltyResult
    {
        /** @var int $events */
        $events = $this->connection->fetchOne(
            "SELECT count(*) FROM outbox WHERE type = :type AND payload->>'paymentId' = :payment_id",
            ['type' => RoutingKey::PaymentRegistered->value, 'payment_id' => $paymentId],
        );
        /** @var array{accruals: int, points: int} $total */
        $total = $this->connection->fetchAssociative(
            'SELECT count(*) AS accruals, CAST(coalesce(sum(points), 0) AS bigint) AS points FROM loyalty_accruals WHERE payment_id = :payment_id',
            ['payment_id' => $paymentId],
        );

        return new LoyaltyResult(
            events: $events,
            publicationIds: array_map(Uuid::fromString(...), array_column($publications, 'id')),
            accruals: $total['accruals'],
            points: $total['points'],
        );
    }
}
