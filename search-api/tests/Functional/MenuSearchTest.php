<?php

declare(strict_types=1);

use App\Infrastructure\Search\Fetcher\MeilisearchMenuFetcher;
use App\Infrastructure\Search\Meilisearch\ClientFactory;
use App\Infrastructure\Search\Meilisearch\MenuIndexName;
use App\Search\Exception\SearchUnavailable;
use App\Search\Fetcher\MenuHit;
use App\Search\Model\Menu\ValueObject\SearchCriteria;
use Meilisearch\Exceptions\ApiException;
use Meilisearch\Exceptions\JsonDecodingException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('searches the actual index with a read key', function (): void {
    $client = ClientFactory::fromKeyFile((string) getenv('SEARCH_KEY_FILE'));
    $hits = (new MeilisearchMenuFetcher($client, new MenuIndexName((string) getenv('MENU_INDEX'))))->fetch(new SearchCriteria('лосось', 'Супы', 390));
    expect(array_map(static fn (MenuHit $item): int => $item->id, $hits))->toBe([7]);
    try {
        $client->getKeys();
        throw new RuntimeException('Read key has access to API keys.');
    } catch (ApiException $exception) {
        expect($exception->httpStatus)->toBe(403);
    }
});

it('rejects an incomplete answer to a fragment search', function (string $body): void {
    $http = new MockHttpClient(new MockResponse($body, ['response_headers' => ['content-type' => 'application/json']]));
    $fetcher = new MeilisearchMenuFetcher(ClientFactory::create($http, 'http://engine.test', 'key'), new MenuIndexName('menu'));
    expect(static fn (): array => $fetcher->fetch(new SearchCriteria('дель', '', null)))->toThrow(UnexpectedValueException::class);
})->with(['{}', '{"results":[{"hits":[]}]}', '{"results":[{"hits":[]},{}]}']);

it('distinguishes an engine failure from empty results', function (string $body, int $status, string $exception): void {
    $http = new MockHttpClient(new MockResponse($body, ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]));
    $fetcher = new MeilisearchMenuFetcher(ClientFactory::create($http, 'http://engine.test', 'key'), new MenuIndexName('menu'));
    expect(static fn (): array => $fetcher->fetch(new SearchCriteria('', '', null)))->toThrow($exception);
})->with([
    ['{}', 503, SearchUnavailable::class],
    ['{}', 403, ApiException::class],
    ['{}', 404, ApiException::class],
    ['invalid', 200, JsonDecodingException::class],
    ['{"results":[{"hits":[{}]}]}', 200, UnexpectedValueException::class],
    ['{}', 200, UnexpectedValueException::class],
]);
