<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Migration\Version20261228221124;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use PHPUnit\Framework\Assert;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;

function bookingConsole(ContainerInterface $container): Application
{
    /** @var Closure(ContainerInterface): Application $createConsole */
    $createConsole = require dirname(__DIR__, 2) . '/config/console.php';
    $console = $createConsole($container);
    $console->setAutoExit(false);

    return $console;
}

it('registers migration commands without connecting to PostgreSQL', function (): void {
    $container = bookingContainer();
    $console = bookingConsole($container);
    expect($console->getName())->toBe('Booking API');
    foreach (['migrations:diff', 'migrations:migrate', 'migrations:status', 'migrations:list', 'migrations:up-to-date'] as $name) {
        expect($console->has($name))->toBeTrue();
    }

    $connection = bookingConnection($container);
    expect($connection->isConnected())->toBeFalse();
});

it('reports the current migration state', function (string $command, string $expected): void {
    $tester = new ApplicationTester(bookingConsole(bookingContainer()));
    expect($tester->run(['command' => $command]))->toBe(0);
    expect($tester->getDisplay())->toContain($expected);
})->with([
    ['migrations:status', 'doctrine_migration_versions'],
    ['migrations:list', Version20261228221124::class],
]);

it('finds no difference between the entities and the migrated database', function (): void {
    $tester = new ApplicationTester(bookingConsole(bookingContainer()));
    expect($tester->run([
        'command' => 'migrations:diff',
        '--allow-empty-diff' => true,
        // То же условие задаёт make migrations-diff.
        '--filter-expression' => '~^(?!doctrine_migration_versions$)~',
    ]))->toBe(0);
    expect($tester->getDisplay())->toContain('No changes detected');
});

it('checks migration history without changing it', function (
    ?ConfigurationArray $configuration,
    int $expectedCode,
    string $message,
): void {
    $container = bookingContainer();
    if ($configuration instanceof ConfigurationArray) {
        $factory = $container->get(DependencyFactory::class);
        Assert::assertInstanceOf(DependencyFactory::class, $factory);
        $factory->setConfigurationLoader($configuration);
    }

    $tester = new ApplicationTester(bookingConsole($container));
    $code = $tester->run(['command' => 'migrations:up-to-date', '--fail-on-unregistered' => true]);
    expect($code)->toBe($expectedCode);
    expect($tester->getDisplay())->toContain($message);
})->with([
    'up to date' => [null, 0, 'Up-to-date!'],
    // Для отсутствующей таблицы истории Doctrine возвращает пустой список применённых версий.
    'pending' => [
        new ConfigurationArray([
            'migrations' => [Version20261228221124::class],
            'table_storage' => ['table_name' => 'console_test_empty_history'],
        ]),
        1,
        'Out-of-date!',
    ],
    'unregistered' => [new ConfigurationArray([]), 2, 'previously executed'],
]);
