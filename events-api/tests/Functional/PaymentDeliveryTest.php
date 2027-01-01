<?php

declare(strict_types=1);

use App\Demo\Command\RecordDeadLetter;
use App\Demo\Fetcher\RunFetcher;
use App\Demo\Model\Run\FailureReason;
use App\Demo\Model\Run\History;
use App\Demo\Model\Run\Run;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Status;
use App\Demo\Model\Run\Step;
use App\Demo\Model\Run\StepRecord;
use App\Demo\Repository\RunRepository;
use App\Infrastructure\Demo\Outbox\InterruptedEventPublisher;
use App\Infrastructure\Demo\Outbox\OutboxPublications;
use App\Infrastructure\Payment\Outbox\EventPublisher;
use App\Infrastructure\Payment\Outbox\UnsentEvent;
use App\Infrastructure\RabbitMq\OrderPaidJson;
use App\Payment\Command\RegisterPayment;
use App\UI\Amqp\MessageCounter;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Symfony\Component\Uid\Uuid;

// Сообщения обрабатывают настоящие контейнеры events-consumer и events-dead-letters, тест только публикует и читает журнал.

function startRun(Scenario $scenario): Run
{
    $run = testRun($scenario);
    service(RunRepository::class)->add($run);

    return $run;
}

function publishRun(Run $run): void
{
    foreach ($run->publicationIds as $publicationId) {
        demoPublisher()->publish(testEvent($run->eventId), $publicationId);
    }
}

/** @param Closure(History): bool $ready */
function awaitHistory(Run $run, Closure $ready): History
{
    $runs = service(RunFetcher::class);
    $deadline = microtime(true) + 20;
    do {
        $history = $runs->findHistory($run->id);
        assert($history instanceof History);
        if ($ready($history)) {
            return $history;
        }
        usleep(50_000);
    } while (microtime(true) < $deadline);

    throw new RuntimeException('Consumer did not finish: ' . json_encode(array_column($history->steps, 'step')));
}

function awaitCompletion(Run $run, Status $status = Status::Completed): History
{
    return awaitHistory($run, static fn (History $history): bool => $history->status(new DateTimeImmutable()) === $status);
}

/** @return list<array{Step, int, bool}> этап, номер доставки и флаг redelivered */
function journal(History $history): array
{
    return array_map(static fn (StepRecord $record): array => [$record->step, $record->delivery, $record->redelivered], $history->steps);
}

/** @return list<FailureReason> причины отказов по порядку этапов */
function failureReasons(History $history): array
{
    return array_values(array_filter(array_column($history->steps, 'reason')));
}

it('registers a payment once and acknowledges it', function (): void {
    $run = startRun(Scenario::Normal);
    publishRun($run);

    $history = awaitCompletion($run);
    expect(journal($history))->toBe([
        [Step::Delivered, 1, false],
        [Step::Committed, 1, false],
        [Step::AckSent, 1, false],
    ]);
    expect($history->payments)->toBe(1);
});

it('delivers the event again when the connection closes after commit', function (): void {
    $run = startRun(Scenario::FailureAfterCommit);
    publishRun($run);

    $history = awaitCompletion($run);
    expect(journal($history))->toBe([
        [Step::Delivered, 1, false],
        [Step::Committed, 1, false],
        [Step::ConnectionClosed, 1, false],
        [Step::Delivered, 2, true],
        [Step::Duplicate, 2, true],
        [Step::AckSent, 2, true],
    ]);
    expect($history->deliveries())->toBe(2);
    expect($history->payments)->toBe(1);
});

it('receives both publications of one event as new messages', function (): void {
    $run = startRun(Scenario::RepeatedPublication);
    publishRun($run);

    $history = awaitCompletion($run);
    expect(journal($history))->toBe([
        [Step::Delivered, 1, false],
        [Step::Committed, 1, false],
        [Step::AckSent, 1, false],
        [Step::Delivered, 1, false],
        [Step::Duplicate, 1, false],
        [Step::AckSent, 1, false],
    ]);
    expect($history->payments)->toBe(1);
});

it('registers the payment on the second attempt after a temporary error', function (): void {
    $run = startRun(Scenario::TemporaryError);
    publishRun($run);

    $history = awaitCompletion($run);
    expect(journal($history))->toBe([
        [Step::Delivered, 1, false],
        [Step::RetryScheduled, 1, false],
        [Step::Delivered, 2, true],
        [Step::Committed, 2, true],
        [Step::AckSent, 2, true],
    ]);
    expect($history->payments)->toBe(1);
});

it('keeps the whole history when the database connection was lost while idle', function (): void {
    // Обрываем только простаивающее соединение обработчика оплат, как это сделал бы перезапуск базы. Ждём, пока оно закроется.
    $closed = service(Connection::class)->fetchFirstColumn(
        <<<'SQL'
            SELECT pg_terminate_backend(pid, 2000) FROM pg_stat_activity
            WHERE datname = current_database() AND application_name = 'events-consumer' AND state = 'idle'
            SQL,
    );
    expect($closed)->toBe([true]);

    $run = startRun(Scenario::Normal);
    publishRun($run);

    $history = awaitHistory($run, static fn (History $history): bool => in_array(Step::AckSent, array_column($history->steps, 'step'), true));
    expect(journal($history))->toBe([
        [Step::Delivered, 1, false],
        [Step::Committed, 1, false],
        [Step::AckSent, 1, false],
    ]);
    expect($history->payments)->toBe(1);
});

it('accrues points once when the publisher loses the database after publishing', function (): void {
    $run = startRun(Scenario::FailureAfterPublish);
    demoPublisher()->publish(testEvent($run->eventId, guestId: Uuid::v7()), array_first($run->publicationIds) ?? Uuid::v7());

    $history = awaitCompletion($run);
    expect(array_map(static fn (StepRecord $record): array => [$history->isFromOutbox($record), $history->publicationNumber($record), $record->step], $history->steps))->toBe([
        [false, 1, Step::Delivered],
        [false, 1, Step::Committed],
        [false, 1, Step::AckSent],
        [true, 1, Step::Published],
        [true, 1, Step::MarkLost],
        [true, 1, Step::Delivered],
        [true, 1, Step::Accrued],
        [true, 1, Step::AckSent],
        [true, 2, Step::Published],
        [true, 2, Step::Delivered],
        [true, 2, Step::Duplicate],
        [true, 2, Step::AckSent],
    ]);
    expect([$history->payments, $history->loyalty?->events, $history->outboxPublications(), $history->loyalty?->accruals, $history->loyalty?->points])
        ->toBe([1, 1, 2, 1, 15]);

    // Обе публикации — это одна строка outbox. Отметка появляется сразу после второй.
    $connection = service(Connection::class);
    $deadline = microtime(true) + 5;
    do {
        $events = $connection->fetchAllAssociative(
            <<<'SQL'
                SELECT DISTINCT o.id, o.sent_at IS NOT NULL AS sent
                FROM demo_publications p JOIN outbox o ON o.id = p.message_id
                WHERE p.run_id = :id
                SQL,
            ['id' => $run->id->toRfc4122()],
        );
    } while (array_column($events, 'sent') !== [true] && microtime(true) < $deadline);
    expect(array_column($events, 'sent'))->toBe([true]);
});

it('allows one simulated failure per run', function (): void {
    $run = startRun(Scenario::FailureAfterPublish);
    $event = new UnsentEvent(Uuid::v7(), 'payment.registered', json_encode(['paymentId' => $run->eventId->toRfc4122()], JSON_THROW_ON_ERROR));
    // Два издателя с собственными соединениями.
    $first = service(OutboxPublications::class);
    $second = service(OutboxPublications::class);
    $attempts = [$first->start($event), $second->start($event)];
    assert($attempts[0] instanceof Uuid && $attempts[1] instanceof Uuid);

    expect($attempts[0]->equals($attempts[1]))->toBeFalse();
    expect($first->claimFailure($attempts[0]))->toBeTrue();
    expect($second->claimFailure($attempts[1]))->toBeFalse();

    // Попытки публикации — ещё не события: в outbox для этой оплаты ничего нет.
    expect(service(RunFetcher::class)->findHistory($run->id)?->loyalty?->events)->toBe(0);
});

it('publishes the event when the demonstration is unavailable', function (): void {
    $published = [];
    $container = senderContainer(static function (UnsentEvent $event) use (&$published): void {
        $published[] = $event->id;
    });
    $broken = DriverManager::getConnection(['driver' => 'pdo_pgsql', 'host' => '127.0.0.1', 'port' => 1]);
    $container->set('demo.connection', $broken);
    $event = new UnsentEvent(Uuid::v7(), 'payment.registered', '{}');
    $publisher = $container->make(InterruptedEventPublisher::class, ['publisher' => $container->get(EventPublisher::class)]);
    assert($publisher instanceof InterruptedEventPublisher);
    $publisher->publish($event);

    expect($published)->toBe([$event->id]);
});

it('moves a message that breaks the contract to the DLQ', function (): void {
    $id = Uuid::v7()->toRfc4122();
    publishRaw($id, 'orders', 'order.paid.test', '{"eventId":"' . $id . '"}');

    expect(awaitDeadLetter($id, 'payments.test.dlq')->getBody())->toContain($id);
});

it('moves an event with the same id and other data to the DLQ', function (): void {
    $event = testEvent();
    $register = service(RegisterPayment\Handler::class);
    expect($register->handle(new RegisterPayment\Command($event)))->toBe(RegisterPayment\Outcome::Recorded);
    expect($register->handle(new RegisterPayment\Command($event)))->toBe(RegisterPayment\Outcome::Duplicate);

    $other = testEvent($event->eventId, amount: 1);
    expect($register->handle(new RegisterPayment\Command($other)))->toBe(RegisterPayment\Outcome::Conflict);
    $id = Uuid::v7()->toRfc4122();
    publishRaw($id, 'orders', 'order.paid.test', (new OrderPaidJson())->encode($other));

    expect(awaitDeadLetter($id, 'payments.test.dlq')->getBody())->toContain($event->eventId->toRfc4122());
});

it('moves the event to the DLQ after three failed attempts', function (): void {
    $run = startRun(Scenario::Normal);
    $event = testEvent($run->eventId);
    $container = eventsContainer();
    $blocker = service(Connection::class, $container);

    // Незавершённая вставка того же события держит обработчик, пока не сработает его lock_timeout.
    $blocker->beginTransaction();
    try {
        service(RegisterPayment\Handler::class, $container)->handle(new RegisterPayment\Command($event));
        $id = array_first($run->publicationIds)?->toRfc4122() ?? '';
        publishRaw($id, 'orders', 'order.paid.test', (new OrderPaidJson())->encode($event));
        $message = awaitDeadLetter($id, 'payments.test.dlq');
    } finally {
        $blocker->rollBack();
    }

    // Флаг redelivered здесь не поможет: из DLQ сообщение приходит с ним даже после одной доставки.
    expect(MessageCounter::Acquired->read($message))->toBe(3);
    $history = service(RunFetcher::class)->findHistory($run->id);
    assert($history instanceof History);
    expect(journal($history))->toBe([
        [Step::Delivered, 1, false],
        [Step::RetryScheduled, 1, false],
        [Step::Delivered, 2, true],
        [Step::RetryScheduled, 2, true],
        [Step::Delivered, 3, true],
        [Step::Rejected, 3, true],
    ]);
    expect($history->payments)->toBe(0);
});

it('records why every attempt failed and that the demo message reached its DLQ', function (): void {
    $run = startRun(Scenario::RetriesExhausted);
    publishRun($run);

    $history = awaitCompletion($run, Status::DeadLettered);
    expect(journal($history))->toBe([
        [Step::Delivered, 1, false],
        [Step::RetryScheduled, 1, false],
        [Step::Delivered, 2, true],
        [Step::RetryScheduled, 2, true],
        [Step::Delivered, 3, true],
        [Step::Rejected, 3, true],
        [Step::DeadLettered, 0, false],
    ]);
    expect(failureReasons($history))
        ->toBe([FailureReason::ProcessingError, FailureReason::ProcessingError, FailureReason::AttemptsExhausted]);
    expect($history->payments)->toBe(0);
});

it('records a demo event that conflicts with the registered payment', function (): void {
    $run = startRun(Scenario::Normal);
    service(RegisterPayment\Handler::class)->handle(new RegisterPayment\Command(testEvent($run->eventId, amount: 1)));
    publishRun($run);

    $history = awaitCompletion($run, Status::DeadLettered);
    expect(journal($history))->toBe([[Step::Delivered, 1, false], [Step::Rejected, 1, false], [Step::DeadLettered, 0, false]]);
    expect(failureReasons($history))->toBe([FailureReason::EventConflict]);
    expect($history->payments)->toBe(1);
});

it('records a dead letter once when it is delivered again', function (): void {
    $run = startRun(Scenario::Normal);
    $record = service(RecordDeadLetter\Handler::class);
    foreach ($run->publicationIds as $publicationId) {
        $record->handle(new RecordDeadLetter\Command($publicationId));
        $record->handle(new RecordDeadLetter\Command($publicationId));
    }

    $history = service(RunFetcher::class)->findHistory($run->id);
    assert($history instanceof History);
    expect($history->deadLetters())->toBe(1);
});
