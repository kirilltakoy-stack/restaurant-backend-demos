<?php

declare(strict_types=1);

use App\Shared\Exception\Unavailable;
use App\UI\Http\ErrorHandler;
use App\UI\Http\JsonResponder;
use App\UI\Http\Response\ErrorResponse;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;
use Slim\Exception\HttpException;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Uid\Uuid;

it('handles routing errors and removes HEAD bodies in Slim', function (
    string $method,
    string $path,
    int $status,
    string $allow,
): void {
    $request = (new ServerRequestFactory())->createServerRequest($method, $path);
    $response = createHttpTestApp()->handle($request);
    expect($response->getStatusCode())->toBe($status);
    expect($response->getHeaderLine('Allow'))->toBe($allow);
    expect(Uuid::isValid($response->getHeaderLine('X-Request-Id')))->toBeTrue();
    if ($status >= 400) {
        expect($response->getHeaderLine('Content-Type'))->toBe('application/json');
        expect($response->getHeaderLine('Cache-Control'))->toBe('no-store');
    }
    if ($method === 'HEAD') {
        expect((string) $response->getBody())->toBe('');
    }
})->with([
    ['GET', '/v1/unknown', 404, ''],
    ['GET', '/v1/reservations', 405, 'POST'],
    ['POST', '/doc', 405, 'GET, HEAD'],
    ['HEAD', '/doc', 200, ''],
    ['HEAD', '/v1/unknown', 404, ''],
    ['HEAD', '/v1/reservations', 405, 'POST'],
]);

it('normalizes HTTP exception codes and hides server titles', function (
    int $code,
    int $status,
    string $message,
    string $errorCode,
): void {
    $request = (new ServerRequestFactory())->createServerRequest('GET', '/failure');
    $exception = new HttpException($request, 'internal detail', $code);
    if ($code >= 500) {
        $exception->setTitle('private server title');
    }
    $handler = bookingContainer()->get(ErrorHandler::class);
    Assert::assertInstanceOf(ErrorHandler::class, $handler);
    $response = $handler($request, $exception, displayErrorDetails: false, logErrors: false, logErrorDetails: false);

    expect($response->getStatusCode())->toBe($status);
    expect($response->getHeaderLine('Content-Type'))->toBe('application/json');
    expect($response->getHeaderLine('Cache-Control'))->toBe('no-store');
    expect(json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR))->toBe(['error' => $message, 'code' => $errorCode]);
})->with([
    [0, 500, 'Внутренняя ошибка сервера.', 'internal_error'],
    [399, 500, 'Внутренняя ошибка сервера.', 'internal_error'],
    [400, 400, 'Ошибка запроса.', 'bad_request'],
    [499, 499, 'Ошибка запроса.', 'http_error'],
    [500, 500, 'Внутренняя ошибка сервера.', 'internal_error'],
    [503, 503, 'Сервис временно не может выполнить запрос.', 'service_unavailable'],
    [599, 599, 'Внутренняя ошибка сервера.', 'internal_error'],
    [600, 500, 'Внутренняя ошибка сервера.', 'internal_error'],
]);

it('answers 503 to a temporary failure of an external system', function (): void {
    $app = createHttpTestApp();
    $app->get('/failure', function (): never {
        throw new class ('private detail') extends Unavailable {
        };
    });
    $request = (new ServerRequestFactory())->createServerRequest('GET', '/failure');

    ['result' => $response, 'log' => $log] = captureErrorLog(static fn (): ResponseInterface => $app->handle($request));
    expect($response->getStatusCode())->toBe(503);
    expect(json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR))
        ->toBe(['error' => 'Сервис временно не может выполнить запрос.', 'code' => 'service_unavailable']);
    Assert::assertStringNotContainsString('private detail', $log);
});

it('returns only the first validation error without logging client errors', function (): void {
    $app = createHttpTestApp();
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/v1/reservations')
        ->withHeader('Content-Type', 'application/json')
        ->withHeader('X-Demo-Run', Uuid::v4()->toRfc4122());
    $request->getBody()->write('{"restaurantId":0,"tableId":-1,"channel":"app"}');

    ['result' => $response, 'log' => $log] = captureErrorLog(static fn (): ResponseInterface => $app->handle($request));
    expect($response->getStatusCode())->toBe(422);
    expect($response->getHeaderLine('Content-Type'))->toBe('application/json');
    expect($response->getHeaderLine('Cache-Control'))->toBe('no-store');
    expect(json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR))
        ->toBe(['error' => 'Идентификатор должен быть положительным целым числом.', 'code' => 'validation_failed']);
    expect($log)->toBe('');
});

it('hides internal errors and logs only safe diagnostics for 5xx', function (string $path, string $class): void {
    $container = bookingContainer();
    $app = createHttpTestApp($container);
    $json = $container->get(JsonResponder::class);
    Assert::assertInstanceOf(JsonResponder::class, $json);
    $app->get('/failure', function (): never {
        throw new InvalidArgumentException('synthetic internal detail');
    });
    $app->get('/encoding', fn (): ResponseInterface => $json->respond(new ErrorResponse(error: "\xFF", code: 'test')));
    $requests = new ServerRequestFactory();
    $clientError = captureErrorLog(static fn (): ResponseInterface => $app->handle($requests->createServerRequest('POST', '/doc')));
    expect($clientError['result']->getStatusCode())->toBe(405);
    expect($clientError['log'])->toBe('');

    $request = $requests->createServerRequest('GET', $path);
    $handler = $container->get(ErrorHandler::class);
    Assert::assertInstanceOf(ErrorHandler::class, $handler);
    $silent = captureErrorLog(static fn (): ResponseInterface => $handler(
        $request,
        new InvalidArgumentException(),
        displayErrorDetails: false,
        logErrors: false,
        logErrorDetails: false,
    ));
    expect($silent['result']->getStatusCode())->toBe(500);
    expect($silent['log'])->toBe('');

    ['result' => $response, 'log' => $entry] = captureErrorLog(static fn (): ResponseInterface => $app->handle($request));
    expect($response->getStatusCode())->toBe(500);
    expect($response->getHeaderLine('Content-Type'))->toBe('application/json');
    expect($response->getHeaderLine('Cache-Control'))->toBe('no-store');
    expect($response->hasHeader('Allow'))->toBeFalse();
    expect(json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR))
        ->toBe(['error' => 'Внутренняя ошибка сервера.', 'code' => 'internal_error']);
    Assert::assertStringContainsString($class, $entry);
    // По ID из ответа запись находится в журнале.
    $requestId = $response->getHeaderLine('X-Request-Id');
    expect(Uuid::isValid($requestId))->toBeTrue();
    Assert::assertStringContainsString($requestId, $entry);
    Assert::assertStringNotContainsString('synthetic internal detail', $entry);
})->with([
    ['/failure', InvalidArgumentException::class],
    ['/encoding', JsonException::class],
]);
