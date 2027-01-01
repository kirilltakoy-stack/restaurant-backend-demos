<?php

declare(strict_types=1);

use App\UI\Http\Action\SwaggerAction;
use App\UI\Http\Action\V1\Search\SearchAction;
use Psr\Container\ContainerInterface;
use Slim\App;

/** @param App<ContainerInterface> $app */
return static function (App $app): void {
    $app->get('/v1/search', SearchAction::class);
    $app->get('/doc', SwaggerAction::class);
};
