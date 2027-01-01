<?php

declare(strict_types=1);

use OpenApi\Annotations\OpenApi;
use OpenApi\Serializer;
use PHPUnit\Framework\Assert;
use Slim\Psr7\Factory\ServerRequestFactory;

it('matches registered Slim routes and OpenAPI operations in both directions', function (): void {
    $app = createHttpTestApp();
    $request = (new ServerRequestFactory())->createServerRequest('GET', '/doc')->withQueryParams(['json' => '']);
    $response = $app->handle($request);
    expect($response->getStatusCode())->toBe(200);
    expect($response->getHeaderLine('Content-Type'))->toBe('application/json');

    $spec = (new Serializer())->deserialize((string) $response->getBody(), OpenApi::class);
    Assert::assertInstanceOf(OpenApi::class, $spec);
    $documented = [];
    foreach ($spec->paths as $path) {
        foreach ($path->operations() as $operation) {
            $documented[] = strtoupper($operation->method) . ' ' . $path->path;
        }
    }

    $registered = [];
    foreach ($app->getRouteCollector()->getRoutes() as $route) {
        foreach ($route->getMethods() as $method) {
            $registered[] = $method . ' ' . $route->getPattern();
        }
    }

    // Страница документации сама не является операцией API.
    Assert::assertEqualsCanonicalizing([...$documented, 'GET /doc'], $registered);
});
