<?php

declare(strict_types=1);

namespace App\Demo\Command\RecordDeadLetter;

use Symfony\Component\Uid\Uuid;

final readonly class Command
{
    public function __construct(public Uuid $publicationId)
    {
    }
}
