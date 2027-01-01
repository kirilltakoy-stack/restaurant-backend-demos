<?php

declare(strict_types=1);

use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var ContainerInterface $container */
$container = require dirname(__DIR__) . '/config/container.php';
/** @var Closure(ContainerInterface): Application $createConsole */
$createConsole = require dirname(__DIR__) . '/config/console.php';

$createConsole($container)->run();
