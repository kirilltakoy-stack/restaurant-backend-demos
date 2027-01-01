<?php

declare(strict_types=1);

namespace App\UI\Http\Response\V1\Demo;

use App\Demo\Model\Run\FailureReason;
use App\Demo\Model\Run\History;
use App\Demo\Model\Run\LoyaltyResult;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Status;
use App\Demo\Model\Run\Step;
use App\Demo\Model\Run\StepRecord;
use DateTimeImmutable;
use JsonSerializable;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(
    schema: 'RunHistory',
    required: ['id', 'eventId', 'scenario', 'status', 'deliveries', 'payments', 'deadLetters', 'loyalty', 'steps'],
    type: 'object',
)]
final readonly class RunHistoryResponse implements JsonSerializable
{
    /**
     * @param ?array{events: int, publications: int, accruals: int, points: int} $loyalty
     * @param list<array{step: string, event: string, publication: int, delivery: int, redelivered: bool, at: string, reason?: string}> $steps
     */
    private function __construct(
        #[OA\Property(type: 'string', format: 'uuid')]
        private string $id,
        #[OA\Property(type: 'string', format: 'uuid')]
        private string $eventId,
        #[OA\Property(type: 'string', enum: Scenario::class)]
        private string $scenario,
        #[OA\Property(
            description: 'dead_lettered — обработка закончена, сообщение попало в DLQ. '
                . 'publish_failed — брокер не подтвердил событие; если оно всё же дошло, статус сменится. '
                . 'timed_out — за 30 секунд обработка не завершилась, но ещё может завершиться позже.',
            type: 'string',
            enum: Status::class,
        )]
        private string $status,
        #[OA\Property(description: 'Сколько доставок события кассы записано в журнал.', type: 'integer')]
        private int $deliveries,
        #[OA\Property(description: 'Сколько оплат с этим событием в базе.', type: 'integer')]
        private int $payments,
        #[OA\Property(description: 'Сколько сообщений запуска попало в DLQ.', type: 'integer')]
        private int $deadLetters,
        #[OA\Property(
            description: 'Что произошло после записи оплаты. Есть только у сценария failure_after_publish, у остальных null.',
            required: ['events', 'publications', 'accruals', 'points'],
            properties: [
                new OA\Property(property: 'events', description: 'Сколько событий payment.registered создано в outbox для этой оплаты.', type: 'integer'),
                new OA\Property(property: 'publications', description: 'Сколько раз событие дошло до брокера.', type: 'integer'),
                new OA\Property(property: 'accruals', description: 'Сколько начислений за эту оплату в базе.', type: 'integer'),
                new OA\Property(property: 'points', description: 'Сколько баллов начислено.', type: 'integer'),
            ],
            type: 'object',
            nullable: true,
        )]
        private ?array $loyalty,
        #[OA\Property(
            description: 'Зафиксированные этапы по порядку. Если база была недоступна, доставка в журнал не попадает, и номера могут идти с пропуском.',
            type: 'array',
            items: new OA\Items(
                required: ['step', 'event', 'publication', 'delivery', 'redelivered', 'at'],
                properties: [
                    new OA\Property(property: 'step', type: 'string', enum: Step::class),
                    new OA\Property(property: 'event', description: 'К какому событию относится шаг.', type: 'string', enum: ['order.paid', 'payment.registered']),
                    new OA\Property(property: 'publication', description: 'Номер публикации этого события.', type: 'integer'),
                    new OA\Property(property: 'delivery', description: 'Номер доставки этого сообщения. У публикации и попадания в DLQ — 0.', type: 'integer'),
                    new OA\Property(property: 'redelivered', description: 'Флаг из сообщения RabbitMQ.', type: 'boolean'),
                    new OA\Property(property: 'at', type: 'string', format: 'date-time'),
                    new OA\Property(
                        property: 'reason',
                        description: 'Причина отказа. Есть только у retry_scheduled и rejected.',
                        type: 'string',
                        enum: FailureReason::class,
                    ),
                ],
                type: 'object',
            ),
        )]
        private array $steps,
    ) {
    }

    public static function fromHistory(History $history, DateTimeImmutable $now): self
    {
        return new self(
            id: $history->run->id->toRfc4122(),
            eventId: $history->run->eventId->toRfc4122(),
            scenario: $history->run->scenario->value,
            status: $history->status($now)->value,
            deliveries: $history->deliveries(),
            payments: $history->payments,
            deadLetters: $history->deadLetters(),
            loyalty: $history->loyalty instanceof LoyaltyResult ? [
                'events' => $history->loyalty->events,
                'publications' => $history->outboxPublications(),
                'accruals' => $history->loyalty->accruals,
                'points' => $history->loyalty->points,
            ] : null,
            steps: array_map(static fn (StepRecord $record): array => [
                'step' => $record->step->value,
                'event' => $history->isFromOutbox($record) ? 'payment.registered' : 'order.paid',
                'publication' => $history->publicationNumber($record),
                'delivery' => $record->delivery,
                'redelivered' => $record->redelivered,
                'at' => $record->at->format(DATE_RFC3339_EXTENDED),
                ...($record->reason instanceof FailureReason ? ['reason' => $record->reason->value] : []),
            ], $history->steps),
        );
    }

    /** @return array{id: string, eventId: string, scenario: string, status: string, deliveries: int, payments: int, deadLetters: int, loyalty: ?array{events: int, publications: int, accruals: int, points: int}, steps: list<array{step: string, event: string, publication: int, delivery: int, redelivered: bool, at: string, reason?: string}>} */
    #[Override]
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'eventId' => $this->eventId,
            'scenario' => $this->scenario,
            'status' => $this->status,
            'deliveries' => $this->deliveries,
            'payments' => $this->payments,
            'deadLetters' => $this->deadLetters,
            'loyalty' => $this->loyalty,
            'steps' => $this->steps,
        ];
    }
}
