<?php

declare(strict_types=1);

namespace App\UI\Amqp;

use App\Infrastructure\RabbitMq\InvalidMessage;
use App\Infrastructure\RabbitMq\PaymentRegisteredReader;
use App\Loyalty\Command\AccruePoints\Outcome;
use App\UI\Amqp\Demo\AccrualObserver;
use League\Tactician\CommandBus;
use Override;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Начисляет баллы за зарегистрированную оплату. Повтор события подтверждает без второго начисления.
 */
final readonly class PaymentRegisteredListener implements MessageListener
{
    public function __construct(
        private PaymentRegisteredReader $reader,
        private CommandBus $bus,
        private AccrualObserver $observer,
        private AttemptLimit $attempts,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function receive(AMQPMessage $message): void
    {
        $this->observer->delivered($message);
        try {
            $command = $this->reader->read($message->getBody());
        } catch (InvalidMessage $exception) {
            $this->logger->error('Message is rejected: ' . $exception->getMessage());
            $this->observer->contractViolated($message);
            $message->reject(requeue: false);

            return;
        }

        /** @var Outcome $outcome */
        $outcome = $this->bus->handle($command);
        if ($outcome === Outcome::Conflict) {
            $this->logger->error('Message is rejected: points are already accrued for other data.', ['payment_id' => $command->paymentId->toRfc4122()]);
            $this->observer->conflictFound($message);
            $message->reject(requeue: false);

            return;
        }

        if ($outcome === Outcome::Accrued) {
            $this->observer->accrued($message);
        } elseif ($outcome === Outcome::Duplicate) {
            $this->observer->duplicateFound($message);
        }

        $message->ack();
        $this->observer->acknowledged($message);
    }

    #[Override]
    public function failed(AMQPMessage $message, Throwable $exception): void
    {
        if ($this->attempts->isReached($message, $exception)) {
            $this->observer->attemptsExhausted($message);
            $message->reject(requeue: false);

            return;
        }

        // Паузу перед повтором задаёт политика очереди.
        $message->reject(requeue: true);
        $this->observer->retryScheduled($message);
    }
}
