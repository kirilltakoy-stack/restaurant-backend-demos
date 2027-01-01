<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

use App\Shared\Health\Dependency;
use Override;
use PhpAmqpLib\Exception\AMQPExceptionInterface;

final readonly class BrokerProbe implements Dependency
{
    public function __construct(private ConnectionFactory $connections)
    {
    }

    #[Override]
    public function name(): string
    {
        return 'broker';
    }

    #[Override]
    public function isAvailable(): bool
    {
        try {
            $this->connections->openForPublishing()->close();

            return true;
        } catch (AMQPExceptionInterface) {
            return false;
        }
    }
}
