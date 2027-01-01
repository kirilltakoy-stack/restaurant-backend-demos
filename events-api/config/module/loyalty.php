<?php

declare(strict_types=1);

use App\Infrastructure\Loyalty\Repository\DbalAccrualRepository;
use App\Loyalty\Repository\AccrualRepository;

// Порты предметной области и их реализации.
return [
    AccrualRepository::class => DI\get(DbalAccrualRepository::class),
];
