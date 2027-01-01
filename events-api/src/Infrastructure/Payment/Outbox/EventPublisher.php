<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Outbox;

use App\Payment\Exception\EventNotPublished;

interface EventPublisher
{
    /**
     * Возвращает управление только после подтверждения брокера.
     *
     * @throws EventNotPublished
     */
    public function publish(UnsentEvent $event): void;
}
