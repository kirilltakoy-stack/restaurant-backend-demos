<?php

declare(strict_types=1);

namespace App\Demo\Command\StartRun;

use App\Demo\Model\Run\Scenario;

final readonly class Command
{
    public function __construct(public Scenario $scenario)
    {
    }
}
