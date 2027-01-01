<?php

declare(strict_types=1);

namespace App\UI\Amqp;

use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

/**
 * Счётчики, которые quorum-очередь передаёт в заголовках. До первого увеличения заголовка нет.
 */
enum MessageCounter: string
{
    // Все прежние выдачи сообщения обработчикам.
    case Acquired = 'x-acquired-count';
    // Только неудачные: reject с возвратом и потеря соединения. Возврат через nack сюда не входит.
    case Failed = 'x-delivery-count';

    public function read(AMQPMessage $message): int
    {
        $headers = $message->has('application_headers') ? $message->get('application_headers') : null;
        $value = $headers instanceof AMQPTable ? $headers->getNativeData()[$this->value] ?? 0 : 0;

        return is_int($value) ? $value : 0;
    }
}
