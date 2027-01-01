<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

use App\Payment\Exception\EventNotPublished;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPExceptionInterface;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use Symfony\Component\Uid\Uuid;

/**
 * Публикует сообщение и ждёт подтверждения брокера.
 */
final readonly class MessagePublisher
{
    // Отличает повторные публикации с одним message_id.
    public const string PUBLICATION_HEADER = 'x-publication-id';
    private const int CONFIRM_TIMEOUT = 2;

    public function __construct(private ConnectionFactory $connections)
    {
    }

    /**
     * @throws EventNotPublished
     */
    public function publish(string $json, Uuid $messageId, RoutingKey $routingKey, ?Uuid $publicationId = null): void
    {
        $connection = null;
        try {
            $connection = $this->connections->openForPublishing();
            $this->publishConfirmed($connection, $json, $messageId, $routingKey, $publicationId);
        } catch (AMQPExceptionInterface $exception) {
            throw new EventNotPublished('Broker did not confirm the event.', previous: $exception);
        } finally {
            $this->close($connection);
        }
    }

    private function publishConfirmed(AbstractConnection $connection, string $json, Uuid $messageId, RoutingKey $routingKey, ?Uuid $publicationId): void
    {
        $confirmed = false;
        $returned = false;
        $channel = $connection->channel();
        $channel->confirm_select();
        $channel->set_ack_handler(static function () use (&$confirmed): void {
            $confirmed = true;
        });
        // Сообщение без подходящей очереди брокер возвращает, но всё равно подтверждает.
        $channel->set_return_listener(static function () use (&$returned): void {
            $returned = true;
        });

        $channel->basic_publish(
            new AMQPMessage($json, [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'message_id' => $messageId->toRfc4122(),
                'type' => $routingKey->messageType(),
                ...($publicationId instanceof Uuid
                    ? ['application_headers' => new AMQPTable([self::PUBLICATION_HEADER => $publicationId->toRfc4122()])]
                    : []),
            ]),
            $routingKey->exchange(),
            $routingKey->value,
            mandatory: true,
        );
        $channel->wait_for_pending_acks_returns(self::CONFIRM_TIMEOUT);

        // Переменные меняют обработчики выше, статический анализ этого не видит.
        /** @var bool $confirmed */
        /** @var bool $returned */
        if (!$confirmed || $returned) {
            throw new EventNotPublished($returned ? 'Broker has no queue for the event.' : 'Broker rejected the event.');
        }
    }

    private function close(?AbstractConnection $connection): void
    {
        try {
            $connection?->close();
        } catch (AMQPExceptionInterface) {
            // Исход публикации уже известен, ошибка закрытия его не меняет.
        }
    }
}
