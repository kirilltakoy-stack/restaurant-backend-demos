<?php

declare(strict_types=1);

namespace App\Booking\Command\Cancel;

use Symfony\Component\Uid\Uuid;

final readonly class Command
{
    public function __construct(public Uuid $runId, public Uuid $id)
    {
    }
}
