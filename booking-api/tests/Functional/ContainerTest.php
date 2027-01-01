<?php

declare(strict_types=1);

use App\UI\Http\JsonResponder;
use App\UI\Http\Response\ErrorResponse;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use League\Tactician\CommandBus;
use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Symfony\Component\Validator\Validator\ValidatorInterface;

it('builds the container and resolves the validator without database credentials', function (): void {
    $previous = getenv('PGPASSWORD_FILE');
    try {
        putenv('PGPASSWORD_FILE');
        $container = bookingContainer();
        Assert::assertInstanceOf(ValidatorInterface::class, $container->get(ValidatorInterface::class));
    } finally {
        putenv($previous === false ? 'PGPASSWORD_FILE' : 'PGPASSWORD_FILE=' . $previous);
    }
});

it('uses the same PSR-17 factory for Slim and JSON responses', function (): void {
    $container = bookingContainer();
    $factory = new class () extends ResponseFactory {
        #[Override]
        public function createResponse(int $code = 200, string $reasonPhrase = ''): ResponseInterface
        {
            return parent::createResponse($code, $reasonPhrase)->withHeader('X-Test-Factory', 'shared');
        }
    };
    $container->set(ResponseFactoryInterface::class, $factory);
    $app = createHttpTestApp($container);
    Assert::assertSame($factory, $app->getResponseFactory());

    $json = $container->get(JsonResponder::class);
    Assert::assertInstanceOf(JsonResponder::class, $json);
    $response = $json->respond(new ErrorResponse(error: 'Стол уже занят', code: 'slot_unavailable'), 409);
    expect($response->getStatusCode())->toBe(409);
    expect($response->getHeaderLine('X-Test-Factory'))->toBe('shared');
    expect($response->getHeaderLine('Content-Type'))->toBe('application/json');
    expect($response->getHeaderLine('Cache-Control'))->toBe('no-store');
    expect((string) $response->getBody())->toBe('{"error":"Стол уже занят","code":"slot_unavailable"}');
});

it('resolves the command bus without creating Doctrine services', function (): void {
    $container = bookingContainer();
    // Даже создание объекта Connection без открытия сокета здесь преждевременно.
    $container->set(Connection::class, static fn (): never => Assert::fail('Unexpected DBAL connection'));
    $container->set(EntityManagerInterface::class, static fn (): never => Assert::fail('Unexpected EntityManager'));

    Assert::assertInstanceOf(CommandBus::class, $container->get(CommandBus::class));
});

it('shares a single DBAL connection with the ORM and connects on the first query', function (): void {
    $container = bookingContainer();
    $entityManager = $container->get(EntityManagerInterface::class);
    $connection = bookingConnection($container);
    Assert::assertInstanceOf(EntityManagerInterface::class, $entityManager);
    Assert::assertSame($connection, $entityManager->getConnection());
    expect($connection->isConnected())->toBeFalse();

    $entityManager->getConnection()->fetchOne('SELECT 1');
    expect($connection->isConnected())->toBeTrue();
});

it('requires a known environment and a cache directory in production', function (?string $env, string $message): void {
    $previous = ['APP_ENV' => getenv('APP_ENV'), 'APP_CACHE_DIR' => getenv('APP_CACHE_DIR')];
    try {
        putenv($env === null ? 'APP_ENV' : 'APP_ENV=' . $env);
        putenv('APP_CACHE_DIR');
        expect(static fn (): mixed => bookingContainer()->get(EntityManagerInterface::class))
            ->toThrow(RuntimeException::class, $message);
    } finally {
        foreach ($previous as $name => $value) {
            putenv($value === false ? $name : $name . '=' . $value);
        }
    }
})->with([
    'missing' => [null, 'APP_ENV'],
    'unknown' => ['staging', 'APP_ENV'],
    'production without cache' => ['production', 'APP_CACHE_DIR'],
]);
