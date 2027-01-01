<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Что произошло с событием запуска.
 */
final readonly class History
{
    private const string TIME_LIMIT = '+30 seconds';
    // Первая публикация остаётся без отметки, поэтому издатель отправляет событие ещё раз.
    private const int OUTBOX_PUBLICATIONS = 2;

    /** @var list<StepRecord> */
    public array $steps;

    /**
     * @param list<StepRecord> $steps
     * @param ?LoyaltyResult $loyalty null, если сценарий заканчивается записью оплаты
     */
    public function __construct(public Run $run, array $steps, public int $payments, public ?LoyaltyResult $loyalty = null)
    {
        // Издатель и обработчик пишут журнал одновременно, поэтому время записи не задаёт порядок этапов.
        $order = fn (StepRecord $record): array => [
            $this->isFromOutbox($record),
            $this->publicationNumber($record),
            $record->step === Step::DeadLettered,
            $record->delivery,
            $record->step->position(),
        ];
        usort($steps, static fn (StepRecord $a, StepRecord $b): int => $order($a) <=> $order($b));
        $this->steps = $steps;
    }

    /**
     * Относится ли шаг к событию из outbox, а не к событию кассы.
     */
    public function isFromOutbox(StepRecord $record): bool
    {
        return $this->outboxNumber($record->publicationId) !== null;
    }

    /**
     * Номер публикации своего события, начиная с 1.
     */
    public function publicationNumber(StepRecord $record): int
    {
        return $this->outboxNumber($record->publicationId) ?? $this->run->publicationNumber($record->publicationId);
    }

    /**
     * Сколько публикаций события об оплате дошло до брокера.
     */
    public function outboxPublications(): int
    {
        return count($this->outboxPublicationsWith(Step::Published, Step::Delivered));
    }

    /**
     * Сколько раз доставлено событие кассы.
     */
    public function deliveries(): int
    {
        return $this->count(Step::Delivered);
    }

    public function deadLetters(): int
    {
        return $this->count(Step::DeadLettered);
    }

    public function status(DateTimeImmutable $now): Status
    {
        $failed = $this->publicationsWith(Step::PublishFailed);
        // Касса отправляет сообщения по очереди и останавливается на первом неподтверждённом.
        // По числу записей судить нельзя: журнал мог потерять шаги целой публикации.
        $sent = $failed === [] ? $this->run->scenario->publications() : max($failed);

        return match (true) {
            count($this->publicationsWith(Step::AckSent, Step::DeadLettered)) >= $sent
                && ($this->deadLetters() > 0 || $this->isLoyaltyFinished())
                => $this->deadLetters() > 0 ? Status::DeadLettered : Status::Completed,
            // При таймауте подтверждения событие могло дойти до обработчика.
            array_diff($failed, $this->publicationsWith(Step::Delivered)) !== [] => Status::PublishFailed,
            $now >= $this->run->createdAt->modify(self::TIME_LIMIT) => Status::TimedOut,
            default => Status::Processing,
        };
    }

    private function count(Step $step): int
    {
        return count(array_filter($this->steps, fn (StepRecord $record): bool => $record->step === $step && !$this->isFromOutbox($record)));
    }

    /**
     * Баллы должны быть в базе, а все публикации — обработаны.
     * Издатель пишет журнал уже после отправки, и Loyalty может его опередить. Поэтому ждём и шаги издателя.
     */
    private function isLoyaltyFinished(): bool
    {
        if (!$this->run->scenario->tracksLoyalty()) {
            return true;
        }

        return ($this->loyalty->accruals ?? 0) > 0
            && $this->outboxPublicationsWith(Step::MarkLost) !== []
            && count($this->outboxPublicationsWith(Step::Published)) >= self::OUTBOX_PUBLICATIONS
            // Публикаций может быть больше двух. ACK нужен каждой, которая дошла до брокера.
            && array_diff($this->outboxPublicationsWith(Step::Published, Step::Delivered), $this->outboxPublicationsWith(Step::AckSent)) === [];
    }

    private function outboxNumber(Uuid $publicationId): ?int
    {
        foreach ($this->loyalty->publicationIds ?? [] as $index => $id) {
            if ($id->equals($publicationId)) {
                return $index + 1;
            }
        }

        return null;
    }

    /** @return list<int> номера публикаций события кассы, у которых есть хотя бы один из шагов */
    private function publicationsWith(Step ...$steps): array
    {
        return $this->numbersWith(false, $steps);
    }

    /** @return list<int> номера публикаций из outbox, у которых есть хотя бы один из шагов */
    private function outboxPublicationsWith(Step ...$steps): array
    {
        return $this->numbersWith(true, $steps);
    }

    /**
     * @param array<Step> $steps
     * @return list<int>
     */
    private function numbersWith(bool $fromOutbox, array $steps): array
    {
        $numbers = [];
        foreach ($this->steps as $record) {
            if ($this->isFromOutbox($record) === $fromOutbox && in_array($record->step, $steps, true)) {
                $numbers[] = $this->publicationNumber($record);
            }
        }

        return array_values(array_unique($numbers));
    }
}
