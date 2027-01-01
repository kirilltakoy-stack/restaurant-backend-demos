<?php

declare(strict_types=1);

namespace App\Demo\Journal;

use App\Demo\Model\Run\FailureReason;
use App\Demo\Model\Run\Step;
use App\Demo\Model\Run\StepRecord;
use App\Demo\Repository\RunRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Записывает этапы обработки для показа на сайте.
 *
 * Журнал только наблюдает: его сбой попадает в лог и не меняет судьбу события.
 */
final readonly class RunJournal
{
    public function __construct(
        private RunRepository $runs,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function record(
        Uuid $publicationId,
        Step $step,
        int $delivery = 0,
        bool $redelivered = false,
        ?FailureReason $reason = null,
    ): void {
        try {
            $this->runs->addStep(new StepRecord($publicationId, $step, $delivery, $redelivered, $this->clock->now(), $reason));
        } catch (Throwable $exception) {
            $this->logger->warning(
                'Step is not recorded: ' . $exception::class,
                ['message_id' => $publicationId->toRfc4122(), 'step' => $step->value],
            );
        }
    }
}
