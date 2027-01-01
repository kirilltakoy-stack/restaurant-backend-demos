<?php

declare(strict_types=1);

use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Tools\Console\Command\DiffCommand;
use Doctrine\Migrations\Tools\Console\Command\ListCommand;
use Doctrine\Migrations\Tools\Console\Command\MigrateCommand;
use Doctrine\Migrations\Tools\Console\Command\StatusCommand;
use Doctrine\Migrations\Tools\Console\Command\UpToDateCommand;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;

/** @return Closure(ContainerInterface): Application */
return static function (ContainerInterface $container): Application {
    $factory = $container->get(DependencyFactory::class);
    if (!$factory instanceof DependencyFactory) {
        throw new UnexpectedValueException('Expected a Doctrine migrations factory.');
    }

    $console = new Application('Booking API');
    $console->addCommand(new DiffCommand($factory));
    $console->addCommand(new MigrateCommand($factory));
    $console->addCommand(new StatusCommand($factory));
    $console->addCommand(new ListCommand($factory));
    $console->addCommand(new UpToDateCommand($factory));

    return $console;
};
