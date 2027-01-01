<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Doctrine\AbstractRepository;
use App\Shared\Exception\Conflict;
use App\Shared\Exception\InvalidValue;
use App\Shared\Exception\NotFound;
use App\Shared\Exception\RuleViolation;
use App\Shared\Exception\Unavailable;
use Composer\Autoload\ClassLoader;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\Assert;

/**
 * Каждый каталог в src, кроме общего кода и внешних слоёв, считается модулем и сразу попадает под правила.
 *
 * @return list<string>
 */
function moduleNames(): array
{
    $directories = glob(dirname(__DIR__, 2) . '/src/*', GLOB_ONLYDIR) ?: [];

    return array_values(array_diff(array_map(basename(...), $directories), ['Infrastructure', 'Shared', 'UI']));
}

/**
 * Папки модулей и общего кода, где Doctrine не нужна: всё, кроме модели.
 *
 * @return list<string>
 */
function namespacesOutsideModel(): array
{
    $namespaces = [];
    foreach ([...moduleNames(), 'Shared'] as $module) {
        foreach (glob(dirname(__DIR__, 2) . '/src/' . $module . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            if (basename($directory) !== 'Model') {
                $namespaces[] = 'App\\' . $module . '\\' . basename($directory);
            }
        }
    }

    return $namespaces;
}

/**
 * Имена классов из src на любой глубине вложенности.
 *
 * @return list<string>
 */
function sourceClasses(string $pattern): array
{
    $source = dirname(__DIR__, 2) . '/src/';
    $classes = [];
    /** @var SplFileInfo $file */
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php') {
            $classes[] = 'App\\' . str_replace('/', '\\', substr($file->getPathname(), strlen($source), -strlen('.php')));
        }
    }

    return array_values(array_filter($classes, static fn (string $class): bool => preg_match($pattern, $class) === 1));
}

/**
 * Pest находит чужой код только по зарегистрированным в Composer префиксам. Цель `Doctrine` для него пуста,
 * и правило с ней проходит всегда, поэтому имя разворачивается в `Doctrine\DBAL`, `Doctrine\ORM` и остальные.
 *
 * @return list<string>
 */
function vendorNamespaces(string ...$roots): array
{
    $prefixes = [];
    foreach (ClassLoader::getRegisteredLoaders() as $loader) {
        $prefixes = [...$prefixes, ...array_keys($loader->getPrefixesPsr4())];
    }

    $namespaces = [];
    foreach ($roots as $root) {
        $matches = array_filter($prefixes, static fn (string $prefix): bool => str_starts_with($prefix, $root . '\\'));
        Assert::assertNotEmpty($matches, $root . ' is not registered in Composer');
        $namespaces = [...$namespaces, ...array_map(static fn (string $prefix): string => rtrim($prefix, '\\'), $matches)];
    }

    return array_values(array_unique($namespaces));
}

// Сущности и объекты-значения несут атрибуты маппинга Doctrine. Остальной предметный код о ней не знает.
it('keeps modules independent of outer layers', function (string $module): void {
    expect('App\\' . $module)->not->toUse(['App\Infrastructure', 'App\UI', ...vendorNamespaces('Slim', 'Psr\Http', 'League\Tactician')]);
})->with(moduleNames());

it('limits Doctrine in modules and the shared kernel to mapping attributes and collections', function (string $module): void {
    expect('App\\' . $module)->not->toUse(vendorNamespaces('Doctrine'))
        ->ignoring(['Doctrine\ORM\Mapping', 'Doctrine\Common\Collections', Types::class]);
})->with([...moduleNames(), 'Shared']);

// Для массива источников Pest требует, чтобы нарушали правило все сразу, поэтому папки проверяются по одной.
it('keeps everything outside models free of Doctrine', function (string $namespace): void {
    expect($namespace)->not->toUse(vendorNamespaces('Doctrine'));
})->with(namespacesOutsideModel());

it('keeps the shared kernel independent of modules and outer layers', function (): void {
    $modules = array_map(static fn (string $module): string => 'App\\' . $module, moduleNames());
    expect('App\Shared')->not->toUse([...$modules, 'App\Infrastructure', 'App\UI', ...vendorNamespaces('Slim', 'Psr\Http', 'League\Tactician')]);
});

// HTTP-статус зависит от категории. Исключение без категории клиент получил бы как ошибку 500.
it('assigns every module exception to a category', function (string $module): void {
    $uncategorized = array_filter(
        sourceClasses('/^App\\\\' . $module . '\\\\Exception\\\\/'),
        static fn (string $exception): bool => array_filter(
            [NotFound::class, Conflict::class, RuleViolation::class, InvalidValue::class, Unavailable::class],
            static fn (string $category): bool => is_subclass_of($exception, $category),
        ) === [],
    );
    // У модуля может не быть своих исключений.
    Assert::assertSame([], array_values($uncategorized), 'Exceptions must extend one of the shared categories');
})->with(moduleNames());

it('keeps the table model independent of reservations', function (): void {
    expect('App\Booking\Model\Table')->not->toUse('App\Booking\Model\Reservation');
});

it('keeps infrastructure independent of HTTP', function (): void {
    expect('App\Infrastructure')->not->toUse(['App\UI', ...vendorNamespaces('Slim', 'Psr\Http')]);
});

// Базовый класс закрепляет за репозиторием одну модель.
it('builds every repository on the shared base class', function (): void {
    $repositories = sourceClasses('/^App\\\\Infrastructure\\\\\w+\\\\Repository\\\\/');
    Assert::assertNotEmpty($repositories);

    foreach ($repositories as $repository) {
        Assert::assertTrue(is_subclass_of($repository, AbstractRepository::class), $repository . ' must extend AbstractRepository');
    }
});

it('keeps HTTP away from infrastructure and repositories', function (): void {
    $repositories = array_map(static fn (string $module): string => 'App\\' . $module . '\\Repository', moduleNames());
    expect('App\UI')->not->toUse(['App\Infrastructure', ...$repositories]);
});

// Шина находит обработчик по имени, поэтому ошибка в нём обнаружилась бы только при вызове.
it('has a callable handler next to every command', function (): void {
    $commands = sourceClasses('/\\\\Command$/D');
    Assert::assertNotEmpty($commands);

    foreach ($commands as $command) {
        $handler = substr($command, 0, -strlen('Command')) . 'Handler';
        Assert::assertTrue(method_exists($handler, 'handle'), $handler . '::handle() is missing');

        $method = new ReflectionMethod($handler, 'handle');
        Assert::assertTrue($method->isPublic(), $handler . '::handle() must be public');
        $types = array_map(static fn (ReflectionParameter $parameter): string => (string) $parameter->getType(), $method->getParameters());
        Assert::assertSame([$command], $types, $handler . '::handle() must accept only its own command');
    }
});
