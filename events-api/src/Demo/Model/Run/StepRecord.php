<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Запись журнала о том, что уже произошло с одной публикацией. Отправка и попадание в DLQ относятся к доставке 0.
 */
final readonly class StepRecord
{
    public function __construct(
        public Uuid $publicationId,
        public Step $step,
        public int $delivery,
        public bool $redelivered,
        public DateTimeImmutable $at,
        public ?FailureReason $reason = null,
    ) {
    }
}
