<?php

declare(strict_types=1);

use App\UI\Http\ErrorHandler;
use App\UI\Http\Middleware\RequestIdMiddleware;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Factory\AppFactory;

/** @return App<ContainerInterface> */
return static function (ContainerInterface $container): App {
    $app = AppFactory::createFromContainer($container);
    /** @var Closure(App<ContainerInterface>): void $registerRoutes */
    $registerRoutes = require __DIR__ . '/routes.php';
    $registerRoutes($app);
    $app->addRoutingMiddleware();

    // Slim выполняет middleware в обратном порядке. Обработчик должен перехватывать и ошибки маршрутизации.
    $app->addErrorMiddleware(
        displayErrorDetails: false,
        logErrors: true,
        logErrorDetails: false,
    )->setDefaultErrorHandler(ErrorHandler::class);

    // Добавлен последним и выполняется первым, чтобы ID запроса был и у ответов с ошибкой.
    $app->add(RequestIdMiddleware::class);

    return $app;
};
