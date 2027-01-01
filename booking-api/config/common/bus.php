<?php

declare(strict_types=1);

use League\Tactician\CommandBus;
use League\Tactician\Handler\CommandHandlerMiddleware;
use League\Tactician\Handler\CommandNameExtractor\ClassNameExtractor;
use League\Tactician\Handler\Locator\CallableLocator;
use League\Tactician\Handler\MethodNameInflector\HandleInflector;
use Psr\Container\ContainerInterface;

return [
    CommandBus::class => static function (ContainerInterface $container): CommandBus {
        // Обработчик лежит рядом с командой: App\...\Reserve\Command -> App\...\Reserve\Handler.
        $locator = new CallableLocator(static function (string $command) use ($container): ?object {
            $class = preg_replace('/\\\\Command$/D', '\\\\Handler', $command);
            if ($class === null || $class === $command || !class_exists($class)) {
                // Если обработчика нет, Tactician сам выбросит MissingHandlerException.
                return null;
            }

            $handler = $container->get($class);
            if (!$handler instanceof $class) {
                throw new LogicException(sprintf('Expected a handler of type %s.', $class));
            }

            return $handler;
        });

        return new CommandBus([
            new CommandHandlerMiddleware(new ClassNameExtractor(), $locator, new HandleInflector()),
        ]);
    },
];
