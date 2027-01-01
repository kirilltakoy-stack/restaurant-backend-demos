<?php

declare(strict_types=1);

use Psr\Container\ContainerInterface;
use Slim\App;

require dirname(__DIR__) . '/vendor/autoload.php';

/** @var ContainerInterface $container */
$container = require dirname(__DIR__) . '/config/container.php';
/** @var Closure(ContainerInterface): App<ContainerInterface> $createApp */
$createApp = require dirname(__DIR__) . '/config/app.php';

$createApp($container)->run();
