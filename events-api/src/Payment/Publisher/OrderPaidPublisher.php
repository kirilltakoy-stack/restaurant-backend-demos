<?php

declare(strict_types=1);

namespace App\Payment\Publisher;

use App\Payment\Event\OrderPaid;
use App\Payment\Exception\EventNotPublished;
use Symfony\Component\Uid\Uuid;

interface OrderPaidPublisher
{
    /**
     * Возвращает управление, только когда брокер принял событие и направил его в очередь.
     *
     * @throws EventNotPublished
     */
    public function publish(OrderPaid $event, Uuid $publicationId): void;
}
