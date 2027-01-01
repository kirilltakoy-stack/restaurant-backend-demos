<?php

declare(strict_types=1);

use App\Shared\Exception\DomainError;
use App\Shared\Exception\Unavailable;
use Composer\Autoload\ClassLoader;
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
 * Pest находит чужой код только по зарегистрированным в Composer префиксам. Цель `Psr\Http` для него пуста,
 * и правило с ней проходит всегда, поэтому имя разворачивается в `Psr\Http\Message` и остальные.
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

// Разрешённый список короче запретного: любая внешняя библиотека в модуле нарушит правило.
it('keeps modules independent of outer layers and libraries', function (string $module): void {
    expect('App\\' . $module)->toOnlyUse(['App\\' . $module, 'App\Shared']);
})->with(moduleNames());

it('keeps the shared kernel independent of modules, outer layers and libraries', function (): void {
    expect('App\Shared')->toOnlyUse('App\Shared');
});

// HTTP-статус зависит от категории. Исключение без категории клиент получил бы как ошибку 500.
it('assigns every module exception to a category', function (string $module): void {
    $uncategorized = array_filter(
        sourceClasses('/^App\\\\' . $module . '\\\\Exception\\\\/'),
        static fn (string $exception): bool => !is_subclass_of($exception, DomainError::class) && !is_subclass_of($exception, Unavailable::class),
    );
    Assert::assertSame([], array_values($uncategorized), 'Exceptions must extend one of the shared categories');
})->with(moduleNames());

it('keeps infrastructure independent of HTTP', function (): void {
    expect('App\Infrastructure')->not->toUse(['App\UI', ...vendorNamespaces('Slim', 'Psr\Http')]);
});

it('keeps HTTP away from infrastructure', function (): void {
    expect('App\UI')->not->toUse('App\Infrastructure');
});
