<?php

declare(strict_types=1);

namespace App\UI\Amqp\Demo;

use App\Demo\Fetcher\RunFetcher;
use App\Demo\Model\Run\FailureReason;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Step;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Показывает доставку на сайте и вызывает сбои по сценарию.
 *
 * Собственные ошибки не передаёт обработчику оплат. Запуск находит по message_id, содержимое сообщения ему не нужно.
 */
final readonly class DeliveryObserver
{
    public function __construct(
        private DeliveryJournal $journal,
        private RunFetcher $runs,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Вызывается до разбора сообщения и записи оплаты.
     *
     * @throws SimulatedFailure если сценарий требует сорвать эту попытку
     */
    public function delivered(AMQPMessage $message): void
    {
        $this->journal->record(Step::Delivered, $message);
        $fails = match ($this->scenarioOf($message)) {
            Scenario::TemporaryError => !$message->isRedelivered(),
            Scenario::RetriesExhausted => true,
            default => false,
        };
        if ($fails) {
            throw new SimulatedFailure('Error requested by the scenario.');
        }
    }

    public function duplicateFound(AMQPMessage $message): void
    {
        $this->journal->record(Step::Duplicate, $message);
    }

    public function retryScheduled(AMQPMessage $message): void
    {
        $this->journal->record(Step::RetryScheduled, $message, FailureReason::ProcessingError);
    }

    // Отказ записываем до ответа брокеру: иначе обработчик DLQ мог бы записать сообщение раньше, чем появится причина.

    public function contractViolated(AMQPMessage $message): void
    {
        $this->journal->record(Step::Rejected, $message, FailureReason::ContractViolation);
    }

    public function conflictFound(AMQPMessage $message): void
    {
        $this->journal->record(Step::Rejected, $message, FailureReason::EventConflict);
    }

    public function attemptsExhausted(AMQPMessage $message): void
    {
        $this->journal->record(Step::Rejected, $message, FailureReason::AttemptsExhausted);
    }

    public function acknowledged(AMQPMessage $message): void
    {
        $this->journal->record(Step::AckSent, $message);
    }

    /**
     * Вызывается после записи оплаты.
     *
     * @return bool true, если соединение закрыто и подтвердить сообщение уже нельзя
     */
    public function committed(AMQPMessage $message): bool
    {
        $this->journal->record(Step::Committed, $message);
        if ($message->isRedelivered() || $this->scenarioOf($message) !== Scenario::FailureAfterCommit) {
            return false;
        }

        // Оплата уже в базе, но брокер об этом не узнает и доставит сообщение ещё раз.
        $message->getChannel()?->getConnection()?->close();
        $this->journal->record(Step::ConnectionClosed, $message);

        return true;
    }

    private function scenarioOf(AMQPMessage $message): ?Scenario
    {
        $publicationId = PublicationId::read($message);
        if (!$publicationId instanceof Uuid) {
            return null;
        }

        try {
            return $this->runs->findScenario($publicationId);
        } catch (Throwable $exception) {
            $this->logger->warning('Scenario is unknown: ' . $exception::class, ['message_id' => $publicationId->toRfc4122()]);

            return null;
        }
    }
}
