<?php

declare(strict_types=1);

use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\Table;
use App\Booking\Model\Table\ValueObject\TableId;
use App\Booking\Repository\ReservationRepository;
use App\Shared\Transaction\Transaction;
use DI\Container;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Assert;
use Psr\Container\ContainerInterface;
use Slim\App;
use Symfony\Component\Uid\Uuid;

function bookingContainer(): Container
{
    /** @var Container $container */
    $container = require dirname(__DIR__) . '/config/container.php';

    return $container;
}

// Без контейнера получаем независимое соединение для проверки блокировок и видимости данных.
function bookingConnection(?ContainerInterface $container = null): Connection
{
    $connection = ($container ?? bookingContainer())->get(Connection::class);
    Assert::assertInstanceOf(Connection::class, $connection);

    return $connection;
}

/** @return array{Transaction, ReservationRepository, EntityManagerInterface} */
function persistenceServices(ContainerInterface $container): array
{
    $transaction = $container->get(Transaction::class);
    $repository = $container->get(ReservationRepository::class);
    $em = $container->get(EntityManagerInterface::class);
    Assert::assertInstanceOf(Transaction::class, $transaction);
    Assert::assertInstanceOf(ReservationRepository::class, $repository);
    Assert::assertInstanceOf(EntityManagerInterface::class, $em);

    return [$transaction, $repository, $em];
}

/** @return App<ContainerInterface> */
function createHttpTestApp(?ContainerInterface $container = null): App
{
    /** @var Closure(ContainerInterface): App<ContainerInterface> $createApp */
    $createApp = require dirname(__DIR__) . '/config/app.php';

    // По умолчанию создаём новый контейнер, чтобы не переиспользовать закрытый после rollback EntityManager.
    return $createApp($container ?? bookingContainer());
}

// Второе соединение проверяет формат ключа независимо от реализации блокировки.
function reservationLockKey(string $runId, int $restaurantId, int $tableId): string
{
    return sprintf('reservation:%s:%d:%d', $runId, $restaurantId, $tableId);
}

function testSlot(string $start = '2035-01-01T18:00:00Z', string $end = '2035-01-01T20:00:00Z'): TimeSlot
{
    return new TimeSlot(new DateTimeImmutable($start), new DateTimeImmutable($end));
}

// Для записи брони Doctrine нужен стол, загруженный через тот же EntityManager.
function storedTable(EntityManagerInterface $em, int $tableId = 2): Table
{
    $table = $em->find(Table::class, ['restaurantId' => 1, 'tableId' => $tableId]);
    Assert::assertInstanceOf(Table::class, $table);

    return $table;
}

function testReservation(
    ?Uuid $id = null,
    ?Uuid $runId = null,
    ?Table $table = null,
    ?TimeSlot $slot = null,
    Channel $channel = Channel::Web,
    ?Uuid $requestId = null,
): Reservation {
    return new Reservation(
        id: $id ?? Uuid::v7(),
        runId: $runId ?? Uuid::v4(),
        table: $table ?? new Table(new TableId(1, 2)),
        slot: $slot ?? testSlot(),
        channel: $channel,
        createdAt: new DateTimeImmutable('2030-01-01T00:00:00Z'),
        requestId: $requestId,
    );
}

/**
 * @template T
 * @param callable(): T $operation
 * @return array{result: T, log: string}
 */
function captureErrorLog(callable $operation): array
{
    $file = tempnam(sys_get_temp_dir(), 'booking-');
    Assert::assertIsString($file);
    $previous = false;
    try {
        $previous = ini_set('error_log', $file);
        Assert::assertIsString($previous);
        $result = $operation();
        $log = file_get_contents($file);
        Assert::assertIsString($log);

        return ['result' => $result, 'log' => $log];
    } finally {
        // error_log действует на весь процесс Pest, в том числе на следующие тесты.
        if ($previous !== false) {
            ini_set('error_log', $previous);
        }
        unlink($file);
    }
}
