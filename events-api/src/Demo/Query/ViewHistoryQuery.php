<?php

declare(strict_types=1);

namespace App\Demo\Query;

use App\Demo\Exception\RunNotFound;
use App\Demo\Fetcher\RunFetcher;
use App\Demo\Model\Run\History;
use Symfony\Component\Uid\Uuid;

final readonly class ViewHistoryQuery
{
    public function __construct(private RunFetcher $runs)
    {
    }

    /**
     * @throws RunNotFound
     */
    public function execute(Uuid $id): History
    {
        return $this->runs->findHistory($id) ?? throw new RunNotFound();
    }
}
