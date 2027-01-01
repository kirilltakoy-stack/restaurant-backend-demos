<?php

declare(strict_types=1);

use DI\ContainerBuilder;

$builder = new ContainerBuilder();
// Модули дополняют общие определения, поэтому подключаются после них.
$builder->addDefinitions(
    ...(glob(__DIR__ . '/common/*.php') ?: []),
    ...(glob(__DIR__ . '/module/*.php') ?: []),
);

return $builder->build();
