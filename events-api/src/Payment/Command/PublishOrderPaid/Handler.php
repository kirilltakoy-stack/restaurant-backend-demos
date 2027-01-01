<?php

declare(strict_types=1);

namespace App\Payment\Command\PublishOrderPaid;

use App\Payment\Exception\EventNotPublished;
use App\Payment\Publisher\OrderPaidPublisher;

final readonly class Handler
{
    public function __construct(private OrderPaidPublisher $publisher)
    {
    }

    /**
     * @throws EventNotPublished
     */
    public function handle(Command $command): void
    {
        $this->publisher->publish($command->event, $command->publicationId);
    }
}
