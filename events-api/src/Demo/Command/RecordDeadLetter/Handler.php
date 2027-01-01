<?php

declare(strict_types=1);

namespace App\Demo\Command\RecordDeadLetter;

use App\Demo\Fetcher\RunFetcher;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Step;
use App\Demo\Model\Run\StepRecord;
use App\Demo\Repository\RunRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

final readonly class Handler
{
    public function __construct(
        private RunRepository $runs,
        private RunFetcher $fetcher,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Ошибку записи не скрывает: сообщение можно подтвердить только после сохранения.
     */
    public function handle(Command $command): void
    {
        if (!$this->fetcher->findScenario($command->publicationId) instanceof Scenario) {
            $this->logger->warning('Dead letter does not belong to any run.', ['message_id' => $command->publicationId->toRfc4122()]);

            return;
        }

        $this->runs->addStep(new StepRecord($command->publicationId, Step::DeadLettered, 0, false, $this->clock->now()));
    }
}
