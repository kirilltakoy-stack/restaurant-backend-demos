<?php

declare(strict_types=1);

namespace App\Payment\Command\RegisterPayment;

use App\Payment\Event\OrderPaid;

final readonly class Command
{
    public function __construct(public OrderPaid $event)
    {
    }
}
