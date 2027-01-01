<?php

declare(strict_types=1);

namespace App\Demo\Fetcher;

use App\Demo\Model\Run\History;
use App\Demo\Model\Run\Scenario;
use Symfony\Component\Uid\Uuid;

interface RunFetcher
{
    /**
     * @return ?Scenario null, если публикация не относится к демонстрации
     */
    public function findScenario(Uuid $publicationId): ?Scenario;

    public function findHistory(Uuid $id): ?History;
}
