<?php

declare(strict_types=1);

use App\Infrastructure\Search\Meilisearch\ClientFactory;
use App\Infrastructure\Search\Meilisearch\MenuIndexName;
use DI\Container;
use Meilisearch\Client;
use PHPUnit\Framework\Assert;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

it('separates temporary engine failures from permanent ones and logs the cause', function (
    MockResponse $answer,
    int $status,
    string $code,
    string $cause,
): void {
    /** @var Container $container */
    $container = require dirname(__DIR__, 2) . '/config/container.php';
    $container->set(Client::class, ClientFactory::create(new MockHttpClient($answer), 'http://engine.test', 'key'));
    $container->set(MenuIndexName::class, new MenuIndexName('menu'));
    /** @var Closure(ContainerInterface): App<ContainerInterface> $createApp */
    $createApp = require dirname(__DIR__, 2) . '/config/app.php';
    $request = (new ServerRequestFactory())->createServerRequest('GET', '/v1/search');

    $file = tempnam(sys_get_temp_dir(), 'search-');
    Assert::assertIsString($file);
    $previous = ini_set('error_log', $file);
    Assert::assertIsString($previous);
    try {
        $response = $createApp($container)->handle($request);
        $log = (string) file_get_contents($file);
    } finally {
        // error_log действует на весь процесс Pest, в том числе на следующие тесты.
        ini_set('error_log', $previous);
        unlink($file);
    }

    expect($response->getStatusCode())->toBe($status);
    $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    Assert::assertIsArray($body);
    expect($body['code'] ?? null)->toBe($code);
    Assert::assertStringContainsString($cause, $log);
    Assert::assertStringContainsString($response->getHeaderLine('X-Request-Id'), $log);
    Assert::assertStringNotContainsString('private detail', $log);
})->with([
    'engine error' => [new MockResponse('{"message":"private detail"}', ['http_code' => 503]), 503, 'service_unavailable', 'ServerException (503)'],
    'connection' => [new MockResponse('', ['error' => 'private detail']), 503, 'service_unavailable', 'TransportException'],
    'engine error with broken JSON' => [new MockResponse('private detail', ['http_code' => 503]), 503, 'service_unavailable', 'ServerException (503)'],
    'gateway error with HTML' => [
        new MockResponse('<h1>private detail</h1>', ['http_code' => 502, 'response_headers' => ['content-type' => 'text/html']]),
        503,
        'service_unavailable',
        'ServerException (502)',
    ],
    // Заголовки 200 уже пришли, а тело оборвалось: это сбой связи, а не некорректный JSON.
    'connection lost inside the body' => [
        new MockResponse(['{"results":[', new RuntimeException('private detail')], ['response_headers' => ['content-type' => 'application/json']]),
        503,
        'service_unavailable',
        'TransportException',
    ],
    'timeout inside the body' => [new MockResponse(['{"results":[', ''], ['response_headers' => ['content-type' => 'application/json']]), 503, 'service_unavailable', 'TimeoutException'],
    'revoked key' => [new MockResponse('{"message":"private detail"}', ['http_code' => 403, 'response_headers' => ['content-type' => 'application/json']]), 500, 'internal_error', 'ApiException (403)'],
]);
