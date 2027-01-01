<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch;

use App\Infrastructure\Search\Meilisearch\Fragment\WordSuffixGenerator;
use App\Search\Model\Menu\ValueObject\SearchCriteria;
use Meilisearch\Client;
use Meilisearch\Exceptions\ApiException;
use RuntimeException;

final readonly class MenuIndexer
{
    private const int TASK_TIMEOUT = 30;

    public function __construct(
        private Client $client,
        private MenuIndexName $index,
        private WordSuffixGenerator $suffixes = new WordSuffixGenerator(),
    ) {
    }

    public function index(string $file): int
    {
        $documents = $this->documents($file);
        $live = $this->index->value;
        $next = $live . '_next';
        $this->ensureIndex($live);
        $this->ensureIndex($next);
        // Предыдущий индекс остаётся под временным именем. Очищаем только его.
        $nextIndex = $this->client->index($next);
        $this->await($nextIndex->deleteAllDocuments());
        $this->await($nextIndex->updateSettings($this->settings()));
        $this->await($nextIndex->addDocuments($documents));
        // Только полностью готовое меню можно отдавать клиентам.
        $this->await($this->client->swapIndexes([[$live, $next]]));

        return count($documents);
    }

    /** @return non-empty-list<array<array-key, mixed>> Проверенные блюда с суффиксами слов названия */
    private function documents(string $file): array
    {
        $menu = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($menu) || !array_is_list($menu) || $menu === []) {
            throw new RuntimeException('Expected a non-empty menu.');
        }

        $documents = [];
        $ids = [];
        foreach ($menu as $dish) {
            if (!is_array($dish) || !is_int($dish['id'] ?? null) || isset($ids[$dish['id']])
                || !is_int($dish['price'] ?? null) || $dish['price'] < 0
                || !is_string($dish['name'] ?? null) || !is_string($dish['group'] ?? null)
                || !is_string($dish['items'] ?? null)) {
                throw new RuntimeException('Invalid or duplicate menu item.');
            }
            $ids[$dish['id']] = true;
            $documents[] = [...$dish, WordSuffixGenerator::FIELD => $this->suffixes->generate($dish['name'])];
        }

        return $documents;
    }

    /** @return array<string, mixed> */
    private function settings(): array
    {
        return [
            'searchableAttributes' => ['name', 'items', WordSuffixGenerator::FIELD],
            'filterableAttributes' => ['group', 'price'],
            'sortableAttributes' => ['id'],
            // ID уникален и завершает сравнение, поэтому сортировка идёт после точности совпадения.
            'rankingRules' => ['words', 'typo', 'proximity', 'attribute', 'exactness', 'sort'],
            'typoTolerance' => [
                'minWordSizeForTypos' => ['oneTypo' => 5, 'twoTypos' => SearchCriteria::MAX_LENGTH + 1],
                'disableOnAttributes' => [WordSuffixGenerator::FIELD],
            ],
        ];
    }

    private function ensureIndex(string $index): void
    {
        try {
            $this->client->getRawIndex($index);
        } catch (ApiException $e) {
            if ($e->httpStatus !== 404) {
                throw $e;
            }
            $this->await($this->client->createIndex($index, ['primaryKey' => 'id']));
        }
    }

    /**
     * Движок выполняет изменения асинхронно, поэтому дожидаемся конца каждой задачи.
     * Метод waitForTask из SDK не подходит: он молча возвращает и проваленную задачу, а время запросов не учитывает.
     */
    private function await(mixed $task): void
    {
        $id = is_array($task) ? $task['taskUid'] ?? null : null;
        if (!is_int($id)) {
            throw new RuntimeException('Missing task ID.');
        }

        $deadline = microtime(true) + self::TASK_TIMEOUT;
        do {
            $status = $this->client->getTask($id)['status'] ?? null;
            if ($status === 'succeeded') {
                return;
            }
            if (!in_array($status, ['enqueued', 'processing'], true)) {
                throw new RuntimeException('Index task failed #' . $id);
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException('Index task timed out #' . $id);
    }
}
