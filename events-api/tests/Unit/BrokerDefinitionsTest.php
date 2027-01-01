<?php

declare(strict_types=1);

use App\Infrastructure\RabbitMq\RoutingKey;
use PHPUnit\Framework\Assert;

// Функциональные тесты не читают payments.dlq, чтобы не трогать настоящие отказы. Её привязки проверяются здесь.

/** @return list<string> очереди, в которые exchange направляет сообщения с этим ключом */
function boundQueues(string $exchange, RoutingKey $key): array
{
    $json = (string) file_get_contents(dirname(__DIR__, 2) . '/docker/development/rabbitmq/definitions.json');
    /** @var array{bindings: list<array{source: string, destination: string, routing_key: string}>} $definitions */
    $definitions = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    $bindings = array_filter(
        $definitions['bindings'],
        static fn (array $binding): bool => $binding['source'] === $exchange && $binding['routing_key'] === $key->value,
    );

    return array_column($bindings, 'destination');
}

it('delivers registered payments to the loyalty queue', function (): void {
    Assert::assertSame(['loyalty'], boundQueues('payments.events', RoutingKey::PaymentRegistered));
    Assert::assertSame(['loyalty.dlq'], boundQueues('payments.dead-letter', RoutingKey::PaymentRegistered));
});

it('processes every event in one queue and separates dead letters', function (RoutingKey $key, string $deadLetterQueue): void {
    Assert::assertSame(['payments'], boundQueues('orders', $key));
    Assert::assertSame([$deadLetterQueue], boundQueues('payments.dead-letter', $key));
})->with([
    'regular' => [RoutingKey::OrderPaid, 'payments.dlq'],
    'demo' => [RoutingKey::OrderPaidDemo, 'payments.demo.dlq'],
]);

it('differs from development in production only by test routes and queue limits', function (): void {
    $root = dirname(__DIR__, 2) . '/docker/';
    // В правах тестовые очереди — часть регулярного выражения, в остальных разделах — отдельные записи.
    $development = str_replace(['|\\\\.test\\\\.dlq', '(\\\\.test\\\\.dlq)?'], '', (string) file_get_contents($root . 'development/rabbitmq/definitions.json'));
    /** @var array{queues: list<array{name: string}>, bindings: list<array{routing_key: string}>, policies: list<array{definition: array<string, int|string>}>} $expected */
    $expected = json_decode($development, true, flags: JSON_THROW_ON_ERROR);
    $isTest = static fn (string $name): bool => preg_match('/\.test(\.dlq)?$/', $name) === 1;
    $expected['queues'] = array_values(array_filter($expected['queues'], static fn (array $queue): bool => !$isTest($queue['name'])));
    $expected['bindings'] = array_values(array_filter($expected['bindings'], static fn (array $binding): bool => !$isTest($binding['routing_key'])));
    // Полная рабочая очередь отказывает издателю, поэтому сообщения не теряются.
    $expected['policies'] = array_map(
        static fn (array $policy): array => [...$policy, 'definition' => [...$policy['definition'], 'max-length' => 1000]],
        $expected['policies'],
    );
    // Полная DLQ вытесняет самые старые отказы: с reject-publish она остановила бы рабочую очередь.
    $expected['policies'][] = [
        'name' => 'dead-letters',
        'vhost' => '/',
        'pattern' => '^(payments(\\.demo)?|loyalty)\\.dlq$',
        'apply-to' => 'quorum_queues',
        'priority' => 0,
        'definition' => ['max-length' => 1000, 'message-ttl' => 7 * 24 * 60 * 60 * 1000],
    ];

    $production = (string) file_get_contents($root . 'production/rabbitmq/definitions.json');

    Assert::assertStringNotContainsString('test', $production);
    // Порядок ключей в политике не важен.
    Assert::assertEquals($expected, json_decode($production, true, flags: JSON_THROW_ON_ERROR));
});
