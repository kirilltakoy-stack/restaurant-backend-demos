<?php

declare(strict_types=1);

namespace App\UI\Amqp\Demo;

use App\Infrastructure\RabbitMq\MessagePublisher;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use Symfony\Component\Uid\Uuid;

/**
 * Находит публикацию по заголовку, а без него по message_id. Тело сообщения для этого не нужно: оно может нарушать контракт.
 */
final readonly class PublicationId
{
    public static function read(AMQPMessage $message): ?Uuid
    {
        $headers = $message->has('application_headers') ? $message->get('application_headers') : null;
        $id = $headers instanceof AMQPTable ? $headers->getNativeData()[MessagePublisher::PUBLICATION_HEADER] ?? null : null;
        $id ??= $message->has('message_id') ? $message->get('message_id') : null;

        return is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null;
    }
}
