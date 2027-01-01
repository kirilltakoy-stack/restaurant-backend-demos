<?php

declare(strict_types=1);

use App\UI\Console\AccruePointsCommand;
use App\UI\Console\ConsumePaymentsCommand;
use App\UI\Console\RecordDeadLettersCommand;
use App\UI\Console\SendOutboxCommand;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Tools\Console\Command\ListCommand;
use Doctrine\Migrations\Tools\Console\Command\MigrateCommand;
use Doctrine\Migrations\Tools\Console\Command\StatusCommand;
use Doctrine\Migrations\Tools\Console\Command\UpToDateCommand;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\CommandLoader\ContainerCommandLoader;

/** @return Closure(ContainerInterface): Application */
return static function (ContainerInterface $container): Application {
    $factory = $container->get(DependencyFactory::class);
    if (!$factory instanceof DependencyFactory) {
        throw new UnexpectedValueException('Expected a Doctrine migrations factory.');
    }

    $console = new Application('Events API');
    $console->addCommand(new MigrateCommand($factory));
    $console->addCommand(new StatusCommand($factory));
    $console->addCommand(new ListCommand($factory));
    $console->addCommand(new UpToDateCommand($factory));
    // Создаются только при вызове: у контейнера миграций нет доступа к брокеру.
    $console->setCommandLoader(new ContainerCommandLoader($container, [
        AccruePointsCommand::NAME => AccruePointsCommand::class,
        ConsumePaymentsCommand::NAME => ConsumePaymentsCommand::class,
        RecordDeadLettersCommand::NAME => RecordDeadLettersCommand::class,
        SendOutboxCommand::NAME => SendOutboxCommand::class,
    ]));

    return $console;
};
