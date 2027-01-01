<?php

declare(strict_types=1);

use App\UI\Http\Action\SwaggerAction;
use App\UI\Http\Action\V1\Booking;
use Psr\Container\ContainerInterface;
use Slim\App;
use Slim\Interfaces\RouteCollectorProxyInterface;

/** @param App<ContainerInterface> $app */
return static function (App $app): void {
    // Slim привязывает замыкание группы к контейнеру, поэтому оно не static.
    $app->group('/v1', function (RouteCollectorProxyInterface $group): void {
        $group->post('/reservations', Booking\ReserveAction::class);
        $group->get('/reservations/{id}', Booking\ViewAction::class);
        $group->post('/reservations/{id}/cancel', Booking\CancelAction::class);

        $group->get('/tables/availability', Booking\AvailabilityAction::class);
    });

    $app->get('/doc', SwaggerAction::class);
};
