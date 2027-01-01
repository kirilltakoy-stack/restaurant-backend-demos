<?php

declare(strict_types=1);

namespace App\Search\Fetcher;

use App\Search\Exception\SearchUnavailable;
use App\Search\Model\Menu\ValueObject\SearchCriteria;

interface MenuFetcher
{
    /**
     * @return list<MenuHit>
     * @throws SearchUnavailable
     */
    public function fetch(SearchCriteria $criteria): array;
}
