<?php

declare(strict_types=1);

namespace App\UI\Amqp;

use App\Infrastructure\Persistence\DatabaseProbe;
use App\Infrastructure\RabbitMq\ConnectionFactory;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPExceptionInterface;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Держит подписку на очередь и восстанавливает её после сбоев брокера и базы.
 */
final class QueueSubscription
{
    private const int PAUSE_SECONDS = 1;

    private bool $stopping = false;

    public function __construct(
        private readonly string $queue,
        private readonly MessageListener $listener,
        private readonly ConnectionFactory $connections,
        private readonly DatabaseProbe $database,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Работает до SIGTERM или SIGINT. Текущее сообщение обрабатывает до конца.
     */
    public function run(): void
    {
        pcntl_async_signals(true);
        foreach ([SIGTERM, SIGINT] as $signal) {
            pcntl_signal($signal, function (): void {
                $this->stopping = true;
            });
        }

        while (!$this->stopping) {
            // Без базы сообщения не получаем: иначе исправные сообщения исчерпали бы попытки.
            if (!$this->database->isAvailable()) {
                $this->logger->warning('Database is unavailable, consumer is paused.');
                sleep(self::PAUSE_SECONDS);
                continue;
            }

            try {
                $this->consume();
            } catch (AMQPExceptionInterface $exception) {
                $this->logger->warning('Broker connection is lost: ' . $exception::class);
                sleep(self::PAUSE_SECONDS);
            }
        }
    }

    private function consume(): void
    {
        $connection = $this->connections->openForConsuming();
        try {
            $channel = $connection->channel();
            $channel->basic_qos(0, 1, false);
            $channel->basic_consume($this->queue, callback: function (AMQPMessage $message) use ($channel): void {
                $this->process($message, $channel);
            });

            // Подписка исчезает, когда её отменили или закрыли соединение.
            while (!$this->stopping && $channel->is_consuming()) {
                try {
                    $channel->wait(timeout: 1);
                } catch (AMQPTimeoutException) {
                    $connection->checkHeartBeat();
                }
            }
        } finally {
            $this->close($connection);
        }
    }

    private function process(AMQPMessage $message, AMQPChannel $channel): void
    {
        // Пока очередь пуста, обрыв соединения с базой незаметен. Без проверки о нём узнала бы первая запись и потерялась.
        if (!$this->database->reconnectIfLost()) {
            $this->returnToQueue($message, $channel);

            return;
        }

        try {
            $this->listener->receive($message);
        } catch (AMQPExceptionInterface $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            if (!$this->database->isAvailable()) {
                $this->returnToQueue($message, $channel);

                return;
            }

            $this->listener->failed($message, $exception);
        }
    }

    /**
     * Возвращает сообщение, не расходуя попытку, и прекращает подписку до возвращения базы.
     */
    private function returnToQueue(AMQPMessage $message, AMQPChannel $channel): void
    {
        // Подписку отменяем раньше, чтобы не получить сообщение сразу.
        $channel->basic_cancel((string) $message->getConsumerTag());
        $message->nack(requeue: true);
        $this->logger->warning('Database is lost, message returned to the queue.');
    }

    private function close(AbstractConnection $connection): void
    {
        try {
            $connection->close();
        } catch (AMQPExceptionInterface) {
            // Соединение уже оборвано, брокер сам вернёт неподтверждённое сообщение.
        }
    }
}
