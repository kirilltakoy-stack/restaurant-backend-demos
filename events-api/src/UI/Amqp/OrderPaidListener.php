<?php

declare(strict_types=1);

namespace App\UI\Amqp;

use App\Infrastructure\RabbitMq\InvalidMessage;
use App\Infrastructure\RabbitMq\OrderPaidJson;
use App\Payment\Command\RegisterPayment\Command;
use App\Payment\Command\RegisterPayment\Outcome;
use App\UI\Amqp\Demo\DeliveryObserver;
use League\Tactician\CommandBus;
use Override;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Регистрирует оплату из сообщения и решает, подтвердить его, повторить или отклонить.
 */
final readonly class OrderPaidListener implements MessageListener
{
    public function __construct(
        private OrderPaidJson $json,
        private CommandBus $bus,
        private DeliveryObserver $observer,
        private AttemptLimit $attempts,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function receive(AMQPMessage $message): void
    {
        $this->observer->delivered($message);
        try {
            $event = $this->json->decode($message->getBody());
        } catch (InvalidMessage $exception) {
            $this->logger->error('Message is rejected: ' . $exception->getMessage());
            $this->observer->contractViolated($message);
            $message->reject(requeue: false);

            return;
        }

        /** @var Outcome $outcome */
        $outcome = $this->bus->handle(new Command($event));
        if ($outcome === Outcome::Conflict) {
            $this->logger->error('Message is rejected: event is already registered with other data.', ['event_id' => $event->eventId->toRfc4122()]);
            $this->observer->conflictFound($message);
            $message->reject(requeue: false);

            return;
        }

        if ($outcome === Outcome::Duplicate) {
            $this->observer->duplicateFound($message);
        } elseif ($this->observer->committed($message)) {
            return;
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
