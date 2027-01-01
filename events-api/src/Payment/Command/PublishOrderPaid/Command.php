<?php

declare(strict_types=1);

namespace App\Payment\Command\PublishOrderPaid;

use App\Payment\Event\OrderPaid;
use Symfony\Component\Uid\Uuid;

final readonly class Command
{
    /** @param Uuid $publicationId новый для каждой отправки, даже если событие то же */
    public function __construct(public OrderPaid $event, public Uuid $publicationId)
    {
    }
}
