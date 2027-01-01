<?php

declare(strict_types=1);

namespace App\UI\Amqp\Demo;

use App\Demo\Command\RecordDeadLetter\Command;
use App\UI\Amqp\MessageListener;
use League\Tactician\CommandBus;
use Override;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Подтверждает для сайта, что сообщение демонстрации действительно попало в DLQ.
 */
final readonly class DeadLetterListener implements MessageListener
{
    private const int PAUSE_SECONDS = 1;

    public function __construct(private CommandBus $bus, private LoggerInterface $logger)
    {
    }

    #[Override]
    public function receive(AMQPMessage $message): void
    {
        $publicationId = PublicationId::read($message);
        if ($publicationId instanceof Uuid) {
            $this->bus->handle(new Command($publicationId));
        } else {
            $this->logger->warning('Dead letter without a valid message_id is dropped.');
        }
        $message->ack();
    }

    /**
     * Ждёт и возвращает сообщение через nack: reject расходовал бы попытки, а после их предела брокер удалил бы сообщение.
     */
    #[Override]
    public function failed(AMQPMessage $message, Throwable $exception): void
    {
        $this->logger->error('Dead letter is not recorded: ' . $exception::class . ' in ' . $exception->getFile() . ':' . $exception->getLine());
        sleep(self::PAUSE_SECONDS);
        $message->nack(requeue: true);
    }
}
