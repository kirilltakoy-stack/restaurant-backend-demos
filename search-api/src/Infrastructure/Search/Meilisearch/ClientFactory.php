<?php

declare(strict_types=1);

namespace App\Infrastructure\Search\Meilisearch;

use Meilisearch\Client;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Собирает клиент Meilisearch с общими для CLI и FPM таймаутом и разбором отказов. */
final readonly class ClientFactory
{
    public static function fromKeyFile(string $file): Client
    {
        $key = trim((string) file_get_contents($file));
        $url = getenv('MEILI_URL');
        if ($key === '' || !$url) {
            throw new RuntimeException('Invalid search configuration.');
        }

        return self::create(HttpClient::create(['max_redirects' => 0, 'max_duration' => 3]), $url, $key);
    }

    /**
     * @param non-empty-string $url
     * @param non-empty-string $key
     */
    public static function create(HttpClientInterface $http, string $url, string $key): Client
    {
        // Psr18Client сам создаёт запросы и потоки, поэтому слой не зависит от фабрик Slim.
        $psr = new Psr18Client(new CompleteResponseHttpClient($http));

        return new Client($url, $key, $psr, $psr, [], $psr);
    }
}
