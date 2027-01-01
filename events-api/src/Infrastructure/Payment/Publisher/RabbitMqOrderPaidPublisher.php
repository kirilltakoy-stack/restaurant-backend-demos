<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Publisher;

use App\Infrastructure\RabbitMq\MessagePublisher;
use App\Infrastructure\RabbitMq\OrderPaidJson;
use App\Infrastructure\RabbitMq\RoutingKey;
use App\Payment\Event\OrderPaid;
use App\Payment\Publisher\OrderPaidPublisher;
use Override;
use Symfony\Component\Uid\Uuid;

final readonly class RabbitMqOrderPaidPublisher implements OrderPaidPublisher
{
    public function __construct(
        private MessagePublisher $publisher,
        private OrderPaidJson $json,
        private RoutingKey $routingKey,
    ) {
    }

    #[Override]
    public function publish(OrderPaid $event, Uuid $publicationId): void
    {
        $this->publisher->publish($this->json->encode($event), $publicationId, $this->routingKey);
    }
}
