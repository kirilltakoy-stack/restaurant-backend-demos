<?php

declare(strict_types=1);

namespace App\UI\Amqp;

use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

interface MessageListener
{
    /**
     * Обрабатывает сообщение и отвечает брокеру.
     *
     * @throws Throwable если обработка сорвалась и ответа брокеру ещё не было
     */
    public function receive(AMQPMessage $message): void;

    /**
     * Решает судьбу сообщения, обработка которого сорвалась при доступной базе.
     */
    public function failed(AMQPMessage $message, Throwable $exception): void;
}
