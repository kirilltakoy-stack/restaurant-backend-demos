<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Connection\AMQPConnectionConfig;
use PhpAmqpLib\Connection\AMQPConnectionFactory;
use SensitiveParameter;

final readonly class ConnectionFactory
{
    private const int HEARTBEAT = 10;

    public function __construct(
        private string $host,
        private string $user,
        #[SensitiveParameter]
        private string $password,
    ) {
    }

    /**
     * Короткое соединение на время HTTP-запроса.
     */
    public function openForPublishing(): AbstractConnection
    {
        return $this->open(heartbeat: 0, timeout: 2);
    }

    /**
     * Долгое соединение обработчика. Heartbeat обнаруживает обрыв, о котором не сообщила сеть.
     */
    public function openForConsuming(): AbstractConnection
    {
        return $this->open(heartbeat: self::HEARTBEAT, timeout: 2 * self::HEARTBEAT);
    }

    private function open(int $heartbeat, int $timeout): AbstractConnection
    {
        $config = new AMQPConnectionConfig();
        $config->setHost($this->host);
        $config->setUser($this->user);
        $config->setPassword($this->password);
        $config->setConnectionTimeout(2);
        $config->setReadTimeout($timeout);
        $config->setWriteTimeout($timeout);
        $config->setHeartbeat($heartbeat);

        return AMQPConnectionFactory::create($config);
    }
}
