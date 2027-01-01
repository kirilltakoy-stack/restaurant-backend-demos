<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Outbox;

use App\Infrastructure\RabbitMq\MessagePublisher;
use App\Infrastructure\RabbitMq\RoutingKey;
use Override;

final readonly class RabbitMqEventPublisher implements EventPublisher
{
    public function __construct(private MessagePublisher $publisher)
    {
    }

    #[Override]
    public function publish(UnsentEvent $event): void
    {
        $this->publisher->publish($event->payload, $event->id, RoutingKey::from($event->type));
    }
}
