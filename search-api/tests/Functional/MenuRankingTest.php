<?php

declare(strict_types=1);

use App\Infrastructure\Search\Fetcher\MeilisearchMenuFetcher;
use App\Infrastructure\Search\Meilisearch\ClientFactory;
use App\Infrastructure\Search\Meilisearch\MenuIndexer;
use App\Infrastructure\Search\Meilisearch\MenuIndexName;
use App\Search\Fetcher\MenuHit;
use App\Search\Model\Menu\ValueObject\SearchCriteria;
use PHPUnit\Framework\Assert;

it('ranks ordinary matches before name fragments and keeps only one hit per dish', function (): void {
    // Отдельный индекс, чтобы не менять опубликованное меню стенда.
    $index = new MenuIndexName('ranking_' . bin2hex(random_bytes(6)));
    $client = ClientFactory::fromKeyFile('/run/secrets/search_master');
    $file = tempnam(sys_get_temp_dir(), 'menu-');
    Assert::assertIsString($file);
    try {
        file_put_contents($file, json_encode([
            ['id' => 1, 'name' => 'Сырники', 'group' => 'Десерты', 'price' => 300, 'items' => 'творог'],
            ['id' => 2, 'name' => 'Сыр', 'group' => 'Закуски', 'price' => 200, 'items' => 'молоко'],
            ['id' => 3, 'name' => 'Сыр', 'group' => 'Закуски', 'price' => 250, 'items' => 'молоко'],
            ['id' => 4, 'name' => 'Минисыр', 'group' => 'Закуски', 'price' => 200, 'items' => 'молоко'],
            ['id' => 5, 'name' => 'Минисыр', 'group' => 'Закуски', 'price' => 210, 'items' => 'сыр'],
            ['id' => 6, 'name' => 'Перепёлка', 'group' => 'Горячее', 'price' => 700, 'items' => 'травы'],
        ], JSON_THROW_ON_ERROR));
        (new MenuIndexer($client, $index))->index($file);
        $fetcher = new MeilisearchMenuFetcher($client, $index);
        $hits = $fetcher->fetch(new SearchCriteria('сыр', '', null));
        expect(array_map(static fn (MenuHit $hit): int => $hit->id, $hits))->toBe([2, 3, 1, 5, 4]);
        expect($hits[3]->markedItems ?? null)->toBe('<mark>сыр</mark>');
        expect($hits[4]->markedName ?? null)->toBe('Мини<mark>сыр</mark>');

        $quail = $fetcher->fetch(new SearchCriteria('пелка', '', null));
        expect(array_map(static fn (MenuHit $hit): string => $hit->markedName, $quail))->toBe(['Пере<mark>пёлка</mark>']);
    } finally {
        unlink($file);
        $client->deleteIndex($index->value);
        $client->deleteIndex($index->value . '_next');
    }
});
