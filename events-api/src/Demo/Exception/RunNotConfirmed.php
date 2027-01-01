<?php

declare(strict_types=1);

namespace App\Demo\Exception;

use App\Demo\Model\Run\Run;
use App\Shared\Exception\Unavailable;

/**
 * Запуск создан, но брокер не подтвердил приём события. Дошло ли оно, покажет история запуска.
 */
final class RunNotConfirmed extends Unavailable
{
    public function __construct(public readonly Run $run, Unavailable $previous)
    {
        parent::__construct('Broker did not confirm the event of the run.', previous: $previous);
    }
}
