<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Outbox;

use App\Infrastructure\Persistence\DatabaseTime;
use App\Infrastructure\RabbitMq\RoutingKey;
use App\Payment\Event\PaymentRegistered;
use App\Payment\Outbox\Outbox;
use Doctrine\DBAL\Connection;
use Override;

final readonly class DbalOutbox implements Outbox
{
    public function __construct(private Connection $connection, private PaymentRegisteredJson $json)
    {
    }

    #[Override]
    public function add(PaymentRegistered $event): void
    {
        $this->connection->insert('outbox', [
            'id' => $event->id->toRfc4122(),
            'type' => RoutingKey::PaymentRegistered->value,
            'payload' => $this->json->encode($event),
            'created_at' => DatabaseTime::format($event->payment->createdAt),
        ]);
    }
}
