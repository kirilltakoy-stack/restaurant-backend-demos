<?php

declare(strict_types=1);

use App\UI\Http\Action\HealthAction;
use App\UI\Http\Action\SwaggerAction;
use App\UI\Http\Action\V1\Demo;
use App\UI\Http\Action\V1\Payment;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Interfaces\RouteCollectorProxyInterface;

/** @param App<ContainerInterface> $app */
return static function (App $app): void {
    // Slim привязывает замыкание группы к контейнеру, поэтому оно не static.
    $app->group('/v1', function (RouteCollectorProxyInterface $group): void {
        $group->post('/events', Payment\AcceptEventAction::class);

        $group->post('/runs', Demo\StartRunAction::class);
        $group->get('/runs/{id}', Demo\ViewRunAction::class);
    });

    $app->get('/health', HealthAction::class);
    $app->get('/doc', SwaggerAction::class);
};
