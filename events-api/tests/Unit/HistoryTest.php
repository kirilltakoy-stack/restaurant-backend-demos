<?php

declare(strict_types=1);

use App\Demo\Model\Run\History;
use App\Demo\Model\Run\LoyaltyResult;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Status;
use App\Demo\Model\Run\Step;
use App\Demo\Model\Run\StepRecord;
use Symfony\Component\Uid\Uuid;

/** @param list<array{Step, int, 2?: int}> $steps этап, номер доставки и номер публикации */
function testHistory(array $steps, Scenario $scenario = Scenario::Normal): History
{
    $time = new DateTimeImmutable('2030-01-01T00:00:00Z');
    $run = testRun($scenario, $time);

    return new History(
        run: $run,
        steps: array_map(static fn (array $step): StepRecord => new StepRecord(
            publicationId: $run->publicationIds[($step[2] ?? 1) - 1] ?? Uuid::v7(),
            step: $step[0],
            delivery: $step[1],
            redelivered: $step[1] > 1,
            at: $time,
        ), $steps),
        payments: 0,
    );
}

it('orders steps by cause rather than by recording order', function (): void {
    $history = testHistory([[Step::Delivered, 2], [Step::Delivered, 1], [Step::Published, 0], [Step::ConnectionClosed, 1], [Step::Committed, 1]]);

    expect(array_column($history->steps, 'step'))
        ->toBe([Step::Published, Step::Delivered, Step::Committed, Step::ConnectionClosed, Step::Delivered]);
});

it('keeps steps of each publication together', function (): void {
    $history = testHistory(
        [[Step::Published, 0, 1], [Step::Published, 0, 2], [Step::Delivered, 1, 1], [Step::Delivered, 1, 2], [Step::AckSent, 1, 1]],
        Scenario::RepeatedPublication,
    );

    expect(array_column($history->steps, 'step'))
        ->toBe([Step::Published, Step::Delivered, Step::AckSent, Step::Published, Step::Delivered]);
});

it('puts the dead letter after all deliveries', function (): void {
    $history = testHistory([[Step::DeadLettered, 0], [Step::Rejected, 2], [Step::Delivered, 2], [Step::Delivered, 1], [Step::Published, 0]]);

    expect(array_column($history->steps, 'step'))
        ->toBe([Step::Published, Step::Delivered, Step::Delivered, Step::Rejected, Step::DeadLettered]);
    expect($history->deadLetters())->toBe(1);
});

it('derives the status from recorded steps', function (array $steps, string $now, Status $status): void {
    /** @var list<array{Step, int}> $steps */
    expect(testHistory($steps)->status(new DateTimeImmutable('2030-01-01T00:00:' . $now . 'Z')))->toBe($status);
})->with([
    'waiting' => [[[Step::Published, 0]], '29', Status::Processing],
    'timed out' => [[[Step::Published, 0]], '30', Status::TimedOut],
    'completed late' => [[[Step::AckSent, 1]], '59', Status::Completed],
    'rejected, not in the DLQ yet' => [[[Step::Rejected, 1]], '01', Status::Processing],
    'dead lettered' => [[[Step::Rejected, 1], [Step::DeadLettered, 0]], '01', Status::DeadLettered],
    'not published' => [[[Step::PublishFailed, 0]], '01', Status::PublishFailed],
    'delivered without confirmation' => [[[Step::PublishFailed, 0], [Step::Delivered, 1]], '01', Status::Processing],
    'nothing recorded' => [[], '01', Status::Processing],
]);

it('waits for both publications', function (array $steps, Status $status, string $now = '01'): void {
    /** @var list<array{Step, int, int}> $steps */
    expect(testHistory($steps, Scenario::RepeatedPublication)->status(new DateTimeImmutable('2030-01-01T00:00:' . $now . 'Z')))->toBe($status);
})->with([
    'first acknowledged' => [[[Step::AckSent, 1, 1]], Status::Processing],
    'both acknowledged' => [[[Step::AckSent, 1, 1], [Step::AckSent, 1, 2]], Status::Completed],
    'one acknowledged, one dead lettered' => [[[Step::AckSent, 1, 1], [Step::DeadLettered, 0, 2]], Status::DeadLettered],
    'only one dead lettered' => [[[Step::DeadLettered, 0, 1]], Status::Processing],
    'second not published' => [[[Step::AckSent, 1, 1], [Step::PublishFailed, 0, 2]], Status::PublishFailed],
    'first lost by the journal' => [[[Step::PublishFailed, 0, 2], [Step::Delivered, 1, 2], [Step::AckSent, 1, 2]], Status::Processing],
    'first lost by the journal, time is over' => [[[Step::PublishFailed, 0, 2], [Step::Delivered, 1, 2], [Step::AckSent, 1, 2]], Status::TimedOut, '31'],
    'first unconfirmed but processed' => [[[Step::PublishFailed, 0, 1], [Step::Delivered, 1, 1], [Step::AckSent, 1, 1]], Status::Completed],
]);

const SENT_TWICE = [[Step::Published, 0, 1], [Step::MarkLost, 0, 1], [Step::Published, 0, 2]];
const SENT_AGAIN = [[Step::PublishFailed, 0, 1], [Step::Published, 0, 2], [Step::MarkLost, 0, 2], [Step::Published, 0, 3]];
const HANDLED_TWICE = [[Step::AckSent, 1, 1], [Step::AckSent, 1, 2]];

/** @param list<array{Step, int, 2?: int}> $steps шаг, номер доставки и номер публикации из outbox; без номера — событие кассы */
function loyaltyHistory(array $steps, int $accruals = 1): History
{
    $time = new DateTimeImmutable('2030-01-01T00:00:00Z');
    $run = testRun(Scenario::FailureAfterPublish, $time);
    $outbox = [Uuid::v7(), Uuid::v7(), Uuid::v7()];
    $incoming = array_first($run->publicationIds) ?? Uuid::v7();

    return new History(
        run: $run,
        steps: array_map(static fn (array $step): StepRecord => new StepRecord(
            publicationId: isset($step[2]) ? $outbox[$step[2] - 1] ?? Uuid::v7() : $incoming,
            step: $step[0],
            delivery: $step[1],
            redelivered: false,
            at: $time,
        ), $steps),
        payments: 1,
        loyalty: new LoyaltyResult(1, $outbox, $accruals, $accruals * 15),
    );
}

it('waits until loyalty handles both publications', function (array $steps, Status $status, int $accruals = 1, string $now = '01'): void {
    /** @var list<array{Step, int, 2?: int}> $steps */
    expect(loyaltyHistory($steps, $accruals)->status(new DateTimeImmutable('2030-01-01T00:00:' . $now . 'Z')))->toBe($status);
})->with([
    'payment acknowledged' => [[[Step::AckSent, 1]], Status::Processing, 0],
    'one publication handled' => [[[Step::AckSent, 1], ...SENT_TWICE, [Step::AckSent, 1, 1]], Status::Processing],
    'one publication handled twice' => [[[Step::AckSent, 1], ...SENT_TWICE, [Step::AckSent, 1, 1], [Step::AckSent, 2, 1]], Status::Processing],
    'both handled' => [[[Step::AckSent, 1], ...SENT_TWICE, ...HANDLED_TWICE], Status::Completed],
    'failure not recorded yet' => [[[Step::AckSent, 1], [Step::Published, 0, 1], [Step::Published, 0, 2], ...HANDLED_TWICE], Status::Processing],
    'second publication not recorded yet' => [[[Step::AckSent, 1], [Step::Published, 0, 1], [Step::MarkLost, 0, 1], ...HANDLED_TWICE], Status::Processing],
    // Подтверждение первой публикации потерялось, поэтому понадобилась третья.
    'extra publication not handled yet' => [[[Step::AckSent, 1], ...SENT_AGAIN, ...HANDLED_TWICE], Status::Processing],
    'extra publication handled' => [[[Step::AckSent, 1], ...SENT_AGAIN, ...HANDLED_TWICE, [Step::AckSent, 1, 3]], Status::Completed],
    'no accrual in the database' => [[[Step::AckSent, 1], ...SENT_TWICE, ...HANDLED_TWICE], Status::Processing, 0],
    'payment not acknowledged' => [[...SENT_TWICE, ...HANDLED_TWICE], Status::Processing],
    'payment dead lettered' => [[[Step::DeadLettered, 0]], Status::DeadLettered, 0],
    'time is over' => [[[Step::AckSent, 1], ...SENT_TWICE, [Step::AckSent, 1, 1]], Status::TimedOut, 1, '30'],
]);

it('separates the cash register event from the outbox event', function (): void {
    $history = loyaltyHistory([
        [Step::Delivered, 1, 2], [Step::Published, 0, 2], [Step::Delivered, 1, 1], [Step::MarkLost, 0, 1], [Step::Published, 0, 1],
        [Step::Delivered, 1], [Step::Published, 0],
    ]);

    expect(array_map(static fn (StepRecord $record): array => [$history->isFromOutbox($record), $history->publicationNumber($record), $record->step], $history->steps))->toBe([
        [false, 1, Step::Published],
        [false, 1, Step::Delivered],
        [true, 1, Step::Published],
        [true, 1, Step::MarkLost],
        [true, 1, Step::Delivered],
        [true, 2, Step::Published],
        [true, 2, Step::Delivered],
    ]);
    expect($history->deliveries())->toBe(1);
    expect($history->outboxPublications())->toBe(2);
});
