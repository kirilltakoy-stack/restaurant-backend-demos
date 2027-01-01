<?php

declare(strict_types=1);

namespace App\Infrastructure\Demo\Sender;

use App\Demo\Sender\FaultySender;
use App\Infrastructure\RabbitMq\MessagePublisher;
use App\Infrastructure\RabbitMq\RoutingKey;
use DateTimeImmutable;
use Override;
use Symfony\Component\Uid\Uuid;

final readonly class RabbitMqFaultySender implements FaultySender
{
    public function __construct(private MessagePublisher $publisher)
    {
    }

    #[Override]
    public function sendIncompleteEvent(Uuid $eventId, DateTimeImmutable $paidAt, Uuid $publicationId): void
    {
        $json = json_encode([
            'eventId' => $eventId->toRfc4122(),
            'amount' => 159_900,
            'currency' => 'RUB',
            'occurredAt' => $paidAt->format(DATE_ATOM),
        ], JSON_THROW_ON_ERROR);

        $this->publisher->publish($json, $publicationId, RoutingKey::OrderPaidDemo);
    }
}
