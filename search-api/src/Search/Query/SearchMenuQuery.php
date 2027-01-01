<?php

declare(strict_types=1);

namespace App\Search\Query;

use App\Search\Exception\SearchUnavailable;
use App\Search\Fetcher\MenuFetcher;
use App\Search\Fetcher\MenuHit;
use App\Search\Model\Menu\ValueObject\SearchCriteria;

final readonly class SearchMenuQuery
{
    public function __construct(private MenuFetcher $menuFetcher)
    {
    }

    /**
     * @return list<MenuHit>
     * @throws SearchUnavailable
     */
    public function execute(SearchCriteria $criteria): array
    {
        return $this->menuFetcher->fetch($criteria);
    }
}
