<?php

declare(strict_types=1);

use App\UI\Http\ErrorHandler;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Driver\API\PostgreSQL\ExceptionConverter;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\ConnectionLost;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

function databaseErrorHandler(): ErrorHandler
{
    $handler = bookingContainer()->get(ErrorHandler::class);
    Assert::assertInstanceOf(ErrorHandler::class, $handler);

    return $handler;
}

it('distinguishes temporary connection failures from configuration errors', function (
    string $detail,
    int $expected,
    bool $lost = false,
): void {
    $state = $lost ? 'HY000' : '08006';
    $driver = new class ('connection to server at "db" failed: ' . $detail, $state) extends AbstractException {
    };
    $error = $lost ? new ConnectionLost($driver, null) : new ConnectionException($driver, null);
    $handler = databaseErrorHandler();
    $request = (new ServerRequestFactory())->createServerRequest('GET', '/v1/tables/availability');

    ['result' => $response, 'log' => $entry] = captureErrorLog(
        static fn (): ResponseInterface => $handler($request, $error, false, true, false),
    );
    expect($response->getStatusCode())->toBe($expected);
    Assert::assertStringNotContainsString($detail, (string) $response->getBody());
    Assert::assertStringContainsString('SQLSTATE=' . $state, $entry);
    Assert::assertStringNotContainsString($detail, $entry);
})->with([
    ['timeout expired', 503],
    ["Connection refused\n\tIs the server running?", 503],
    ['server closed the connection unexpectedly', 503, true],
    ['FATAL: password authentication failed', 500],
    ['FATAL: no pg_hba.conf entry', 500],
    ['unknown error', 500],
]);

it('reports aborted transactions as unavailable without masking unrelated database errors', function (
    string $state,
    int $expected,
): void {
    $driver = new class ('internal database detail', $state) extends AbstractException {
    };
    $error = (new ExceptionConverter())->convert($driver, null);
    $handler = databaseErrorHandler();
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/v1/reservations');
    $response = $handler($request, $error, false, false, false);

    expect($response->getStatusCode())->toBe($expected);
    $body = $expected === 503
        ? ['error' => 'Сервис временно не может выполнить запрос.', 'code' => 'service_unavailable']
        : ['error' => 'Внутренняя ошибка сервера.', 'code' => 'internal_error'];
    expect(json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR))->toBe($body);
})->with([
    ['40P01', 503],
    ['40001', 503],
    ['23505', 500],
    ['25006', 500],
]);
