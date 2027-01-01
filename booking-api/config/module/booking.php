<?php

declare(strict_types=1);

use App\Booking\Fetcher\AvailabilityFetcher;
use App\Booking\Repository\ReservationRepository;
use App\Booking\Repository\TableRepository;
use App\Booking\Transaction\ReservationLock;
use App\Infrastructure\Booking\Fetcher\DbalAvailabilityFetcher;
use App\Infrastructure\Booking\Repository\DoctrineReservationRepository;
use App\Infrastructure\Booking\Repository\DoctrineTableRepository;
use App\Infrastructure\Booking\Transaction\PostgresReservationLock;
use App\Infrastructure\Booking\Transaction\SlotOverlapTranslator;

// Порты предметной области и их реализации.
return [
    ReservationLock::class => DI\get(PostgresReservationLock::class),
    ReservationRepository::class => DI\get(DoctrineReservationRepository::class),
    TableRepository::class => DI\get(DoctrineTableRepository::class),
    AvailabilityFetcher::class => DI\get(DbalAvailabilityFetcher::class),
    'database.error_translators' => DI\add([DI\get(SlotOverlapTranslator::class)]),
];
