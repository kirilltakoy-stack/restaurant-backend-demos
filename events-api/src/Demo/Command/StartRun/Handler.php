<?php

declare(strict_types=1);

namespace App\Demo\Command\StartRun;

use App\Demo\CashRegister\CashRegister;
use App\Demo\Exception\RunNotConfirmed;
use App\Demo\Journal\RunJournal;
use App\Demo\Model\Run\Run;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Step;
use App\Demo\Repository\RunRepository;
use App\Demo\Sender\FaultySender;
use App\Shared\Exception\Unavailable;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

final readonly class Handler
{
    public function __construct(
        private RunRepository $runs,
        private RunJournal $journal,
        private CashRegister $cashRegister,
        private FaultySender $faultySender,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws RunNotConfirmed
     */
    public function handle(Command $command): Run
    {
        $run = new Run(
            id: Uuid::v7(),
            eventId: Uuid::v7(),
            scenario: $command->scenario,
            createdAt: $this->clock->now(),
            publicationIds: array_map(Uuid::v7(...), range(1, $command->scenario->publications())),
        );
        // Запуск сохраняем до публикации: обработчик может получить событие раньше, чем придёт подтверждение брокера.
        $this->runs->add($run);

        foreach ($run->publicationIds as $publicationId) {
            try {
                $this->send($run, $publicationId);
            } catch (Unavailable $exception) {
                $this->journal->record($publicationId, Step::PublishFailed);

                throw new RunNotConfirmed($run, $exception);
            }
            $this->journal->record($publicationId, Step::Published);
        }

        return $run;
    }

    /**
     * @throws Unavailable
     */
    private function send(Run $run, Uuid $publicationId): void
    {
        if ($run->scenario === Scenario::ContractViolation) {
            // Касса такое сообщение отправить не может: её XML проверяется до публикации.
            $this->faultySender->sendIncompleteEvent($run->eventId, $run->createdAt, $publicationId);

            return;
        }

        $this->cashRegister->reportPayment(
            $run->eventId,
            $run->createdAt,
            $publicationId,
            // Без гостя баллы начислять некому.
            $run->scenario->tracksLoyalty() ? Uuid::v7() : null,
        );
    }
}
