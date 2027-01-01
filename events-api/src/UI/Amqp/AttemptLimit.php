<?php

declare(strict_types=1);

namespace App\UI\Amqp;

use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Разрешает три попытки обработать сообщение.
 */
final readonly class AttemptLimit
{
    private const int MAX_ATTEMPTS = 3;

    public function __construct(private LoggerInterface $logger)
    {
    }

    /**
     * Записывает неудачную попытку в лог.
     *
     * @return bool true, если попыток больше нет
     */
    public function isReached(AMQPMessage $message, Throwable $exception): bool
    {
        $attempt = MessageCounter::Failed->read($message) + 1;
        $reached = $attempt >= self::MAX_ATTEMPTS;
        $this->logger->error(
            $exception::class . ' in ' . $exception->getFile() . ':' . $exception->getLine(),
            ['attempt' => $attempt, 'retry' => !$reached],
        );

        return $reached;
    }
}
