<?php

declare(strict_types=1);

use App\Demo\Model\Run\Step;
use App\Demo\Repository\RunRepository;
use App\Payment\Repository\PaymentRepository;
use App\UI\Http\Request\XmlBody;
use DI\Container;
use PHPUnit\Framework\Assert;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Symfony\Component\Uid\Uuid;

/** @return array{status: int, body: array<array-key, mixed>} */
function requestEvents(string $method, string $path, string $body = '', string $type = 'application/json', ?Container $container = null): array
{
    /** @var Closure(ContainerInterface): App<ContainerInterface> $createApp */
    $createApp = require dirname(__DIR__, 2) . '/config/app.php';
    $request = (new ServerRequestFactory())->createServerRequest($method, $path)
        ->withHeader('Content-Type', $type)
        ->withBody((new StreamFactory())->createStream($body));
    $response = $createApp($container ?? eventsContainer())->handle($request);
    expect(Uuid::isValid($response->getHeaderLine('X-Request-Id')))->toBeTrue();
    $data = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
    Assert::assertIsArray($data);

    return ['status' => $response->getStatusCode(), 'body' => $data];
}

it('runs a scenario and returns the recorded history', function (string $scenario, int $deliveries, string $status = 'completed', int $payments = 1, int $deadLetters = 0, ?array $loyalty = null): void {
    $started = requestEvents('POST', '/v1/runs', json_encode(['scenario' => $scenario], JSON_THROW_ON_ERROR));
    expect($started['status'])->toBe(202);
    $id = $started['body']['id'] ?? null;
    Assert::assertIsString($id);

    $deadline = microtime(true) + 10;
    do {
        usleep(50_000);
        $history = requestEvents('GET', '/v1/runs/' . $id)['body'];
    } while (($history['status'] ?? null) === 'processing' && microtime(true) < $deadline);

    expect($history)->toMatchArray([
        'status' => $status,
        'scenario' => $scenario,
        'deliveries' => $deliveries,
        'payments' => $payments,
        'deadLetters' => $deadLetters,
        'loyalty' => $loyalty,
    ]);
    $steps = $history['steps'] ?? null;
    Assert::assertIsArray($steps);
    expect(array_first(array_column($steps, 'step')))->toBe('published');
})->with([
    ['normal', 1],
    ['failure_after_commit', 2],
    ['repeated_publication', 2],
    ['temporary_error', 2],
    ['retries_exhausted', 3, 'dead_lettered', 0, 1],
    ['contract_violation', 1, 'dead_lettered', 0, 1],
    ['failure_after_publish', 1, 'completed', 1, 0, ['events' => 1, 'publications' => 2, 'accruals' => 1, 'points' => 15]],
]);

it('accepts a cash register notification', function (): void {
    $id = Uuid::v7();
    $guestId = Uuid::v7();
    expect(requestEvents('POST', '/v1/events', notificationXml(['EventId' => $id->toRfc4122(), 'GuestId' => $guestId->toRfc4122()]), 'application/xml'))
        ->toBe(['status' => 202, 'body' => ['eventId' => $id->toRfc4122(), 'status' => 'published']]);

    $deadline = microtime(true) + 10;
    do {
        try {
            $payment = service(PaymentRepository::class)->get($id);
            expect($payment->orderNumber->value)->toBe(731);
            expect($payment->guestId?->toRfc4122())->toBe($guestId->toRfc4122());

            return;
        } catch (RuntimeException) {
            usleep(50_000);
        }
    } while (microtime(true) < $deadline);
    Assert::fail('Payment is not registered.');
});

it('rejects invalid requests', function (string $method, string $path, string $body, string $type, int $status, string $code): void {
    $response = requestEvents($method, $path, $body, $type);
    expect($response['status'])->toBe($status);
    expect($response['body']['code'] ?? null)->toBe($code);
})->with([
    'unknown scenario' => ['POST', '/v1/runs', '{"scenario":"unknown"}', 'application/json', 422, 'validation_failed'],
    'missing scenario' => ['POST', '/v1/runs', '{}', 'application/json', 422, 'validation_failed'],
    'broken JSON' => ['POST', '/v1/runs', '{', 'application/json', 400, 'bad_request'],
    'wrong JSON type' => ['POST', '/v1/runs', '{}', 'text/plain', 415, 'unsupported_media_type'],
    'wrong XML type' => ['POST', '/v1/events', '{}', 'application/json', 415, 'unsupported_media_type'],
    'broken XML' => ['POST', '/v1/events', '<OrderPaid>', 'application/xml', 422, 'validation_failed'],
    'invalid guest' => ['POST', '/v1/events', notificationXml(['GuestId' => '1']), 'application/xml', 422, 'validation_failed'],
    'large XML' => ['POST', '/v1/events', str_repeat(' ', XmlBody::MAX_BYTES + 1), 'application/xml', 413, 'payload_too_large'],
    'invalid run id' => ['GET', '/v1/runs/1', '', '', 422, 'validation_failed'],
    'unknown run' => ['GET', '/v1/runs/019b52ab-1442-7000-8000-000000000002', '', '', 404, 'run_not_found'],
    'unknown route' => ['GET', '/v1/unknown', '', '', 404, 'route_not_found'],
    'wrong method' => ['GET', '/v1/events', '', '', 405, 'method_not_allowed'],
]);

it('reports available dependencies', function (): void {
    expect(requestEvents('GET', '/health'))
        ->toBe(['status' => 200, 'body' => ['status' => 'ok', 'checks' => ['database' => true, 'broker' => true]]]);
});

it('keeps the publication result when the journal fails', function (bool $confirmed, int $status, ?string $code): void {
    $container = eventsContainer();
    $container->set(LoggerInterface::class, new NullLogger());
    $container->set('demo.order_paid_publisher', $confirmed ? acceptingBroker() : unavailableBroker());
    $container->set(RunRepository::class, brokenJournal(Step::Published, Step::PublishFailed));

    $response = requestEvents('POST', '/v1/runs', '{"scenario":"normal"}', container: $container);
    expect($response['status'])->toBe($status);
    expect($response['body']['code'] ?? null)->toBe($code);
    expect($response['body'])->toHaveKeys(['id', 'eventId']);
})->with([
    'confirmed' => [true, 202, null],
    'not confirmed' => [false, 503, 'event_not_confirmed'],
]);

it('gives access to the history of an unconfirmed run', function (): void {
    $container = eventsContainer();
    $container->set(LoggerInterface::class, new NullLogger());
    $container->set('demo.order_paid_publisher', unavailableBroker());
    $response = requestEvents('POST', '/v1/runs', '{"scenario":"normal"}', container: $container);
    expect($response['status'])->toBe(503);
    $id = $response['body']['id'] ?? null;
    Assert::assertIsString($id);

    expect(requestEvents('GET', '/v1/runs/' . $id)['body'])
        ->toMatchArray(['id' => $id, 'status' => 'publish_failed', 'deliveries' => 0, 'payments' => 0]);
});
