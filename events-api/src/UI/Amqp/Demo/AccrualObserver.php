<?php

declare(strict_types=1);

namespace App\UI\Amqp\Demo;

use App\Demo\Model\Run\FailureReason;
use App\Demo\Model\Run\Step;
use PhpAmqpLib\Message\AMQPMessage;

/**
 * Показывает на сайте, как обрабатывается событие об оплате. На начисление не влияет.
 */
final readonly class AccrualObserver
{
    public function __construct(private DeliveryJournal $journal)
    {
    }

    public function delivered(AMQPMessage $message): void
    {
        $this->journal->record(Step::Delivered, $message);
    }

    public function accrued(AMQPMessage $message): void
    {
        $this->journal->record(Step::Accrued, $message);
    }

    public function duplicateFound(AMQPMessage $message): void
    {
        $this->journal->record(Step::Duplicate, $message);
    }

    public function acknowledged(AMQPMessage $message): void
    {
        $this->journal->record(Step::AckSent, $message);
    }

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

    public function retryScheduled(AMQPMessage $message): void
    {
        $this->journal->record(Step::RetryScheduled, $message, FailureReason::ProcessingError);
    }
}
