<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Fetcher;

use App\Infrastructure\Search\Meilisearch\Fragment\FragmentQuery;
use App\Infrastructure\Search\Meilisearch\Fragment\FragmentQueryBuilder;
use App\Infrastructure\Search\Meilisearch\Fragment\WordSuffixGenerator;
use App\Infrastructure\Search\Meilisearch\MenuHitReader;
use App\Infrastructure\Search\Meilisearch\MenuIndexName;
use App\Search\Exception\SearchUnavailable;
use App\Search\Fetcher\MenuFetcher;
use App\Search\Fetcher\MenuHit;
use App\Search\Model\Menu\ValueObject\SearchCriteria;
use Meilisearch\Client;
use Meilisearch\Contracts\SearchQuery;
use Meilisearch\Exceptions\CommunicationException;
use Override;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use UnexpectedValueException;

final readonly class MeilisearchMenuFetcher implements MenuFetcher
{
    private const int LIMIT = 1000;
    private const array FIELDS = ['name', 'items'];

    public function __construct(
        private Client $client,
        private MenuIndexName $index,
        private FragmentQueryBuilder $fragmentQueryBuilder = new FragmentQueryBuilder(),
        private MenuHitReader $hitReader = new MenuHitReader(),
    ) {
    }

    #[Override]
    public function fetch(SearchCriteria $criteria): array
    {
        $fragmentQueries = $this->fragmentQueryBuilder->build($criteria->query);
        try {
            $answer = $this->client->multiSearch($this->queries($criteria, $fragmentQueries));
        } catch (CommunicationException|ServerExceptionInterface $exception) {
            // Отказ 4xx означает неверный ключ, индекс или фильтр. Повтор его не исправит, поэтому он остаётся ошибкой 500.
            throw new SearchUnavailable('Search request failed.', previous: $exception);
        }

        $results = is_array($answer) ? $answer['results'] ?? null : null;
        // На каждую выборку приходит один результат, в том же порядке.
        if (!is_array($results) || count($results) !== count($fragmentQueries) + 1) {
            throw new UnexpectedValueException('Missing search results.');
        }

        return $this->merge(array_values($results), $fragmentQueries);
    }

    /**
     * @param list<FragmentQuery> $fragmentQueries
     * @return non-empty-list<SearchQuery> Обычная выборка, затем по одной на каждый фрагмент
     */
    private function queries(SearchCriteria $criteria, array $fragmentQueries): array
    {
        $query = (new SearchQuery())
            ->setIndexUid($this->index->value)
            ->setQuery($criteria->query)
            ->setMatchingStrategy('all')
            ->setFilter($this->filters($criteria))
            ->setAttributesToSearchOn(self::FIELDS)
            ->setAttributesToRetrieve(['id', 'name', 'items', 'group', 'price'])
            ->setAttributesToHighlight(self::FIELDS)
            ->setHighlightPreTag('<mark>')
            ->setHighlightPostTag('</mark>')
            ->setSort(['id:asc'])
            ->setLimit(self::LIMIT);

        $queries = [$query];
        foreach ($fragmentQueries as $fragmentQuery) {
            // Методы SearchQuery меняют сам объект, поэтому каждая выборка получает копию.
            $queries[] = (clone $query)
                ->setQuery($fragmentQuery->text)
                ->setAttributesToSearchOn([...self::FIELDS, WordSuffixGenerator::FIELD]);
        }

        return $queries;
    }

    /** @return list<non-empty-string> */
    private function filters(SearchCriteria $criteria): array
    {
        $filters = [];
        if ($criteria->category !== '') {
            // Категория — строковый литерал, даже если в ней есть кавычки или операторы.
            $filters[] = 'group = ' . json_encode($criteria->category, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($criteria->price !== null) {
            $filters[] = 'price <= ' . $criteria->price;
        }

        return $filters;
    }

    /**
     * @param list<mixed> $results
     * @param list<FragmentQuery> $fragmentQueries
     * @return list<MenuHit>
     */
    private function merge(array $results, array $fragmentQueries): array
    {
        // Обычная выборка идёт первой: даже совпадение с опечаткой важнее фрагмента.
        $hits = $this->hitReader->read(array_shift($results));
        foreach ($fragmentQueries as $position => $fragmentQuery) {
            $hits = [...$hits, ...$this->hitReader->read($results[$position] ?? null, $fragmentQuery->fragment)];
        }

        $unique = [];
        foreach ($hits as $hit) {
            $unique[$hit->id] ??= $hit;
        }

        return array_slice(array_values($unique), 0, self::LIMIT);
    }
}
