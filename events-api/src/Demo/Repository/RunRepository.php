<?php

declare(strict_types=1);

namespace App\Demo\Repository;

use App\Demo\Model\Run\Run;
use App\Demo\Model\Run\StepRecord;

interface RunRepository
{
    public function add(Run $run): void;

    /**
     * Дополняет журнал запуска. Публикации, которые не относятся к демонстрации, пропускает.
     * Попадание публикации в DLQ записывает один раз.
     */
    public function addStep(StepRecord $record): void;
}
