<?php

declare(strict_types=1);

use App\Infrastructure\Search\Meilisearch\ClientFactory;
use App\Infrastructure\Search\Meilisearch\MenuIndexer;
use App\Infrastructure\Search\Meilisearch\MenuIndexName;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

function engineAnswer(string $body): MockResponse
{
    return new MockResponse($body, ['response_headers' => ['content-type' => 'application/json']]);
}

it('stops before the swap when an asynchronous task does not succeed', function (string $status): void {
    $http = new MockHttpClient([
        engineAnswer('{}'),
        engineAnswer('{}'),
        engineAnswer('{"taskUid":10}'),
        engineAnswer('{"status":"succeeded"}'),
        engineAnswer('{"taskUid":11}'),
        engineAnswer('{"status":"succeeded"}'),
        engineAnswer('{"taskUid":12}'),
        engineAnswer('{"status":"' . $status . '"}'),
    ]);
    $indexer = new MenuIndexer(ClientFactory::create($http, 'http://engine.test', 'key'), new MenuIndexName('menu'));
    expect(static fn (): int => $indexer->index((string) getenv('MENU_FILE')))
        ->toThrow(RuntimeException::class, 'Index task failed #12');
    expect($http->getRequestsCount())->toBe(8);
})->with(['failed', 'canceled']);

it('swaps the prepared index with the published one', function (): void {
    $swap = engineAnswer('{"taskUid":13}');
    $http = new MockHttpClient([
        engineAnswer('{}'),
        engineAnswer('{}'),
        engineAnswer('{"taskUid":10}'),
        engineAnswer('{"status":"succeeded"}'),
        engineAnswer('{"taskUid":11}'),
        engineAnswer('{"status":"succeeded"}'),
        engineAnswer('{"taskUid":12}'),
        engineAnswer('{"status":"succeeded"}'),
        $swap,
        engineAnswer('{"status":"succeeded"}'),
    ]);
    (new MenuIndexer(ClientFactory::create($http, 'http://engine.test', 'key'), new MenuIndexName('menu')))
        ->index((string) getenv('MENU_FILE'));
    expect($swap->getRequestUrl())->toBe('http://engine.test/swap-indexes');
    expect($swap->getRequestOptions()['body'] ?? null)->toBe('[{"indexes":["menu","menu_next"]}]');
});
