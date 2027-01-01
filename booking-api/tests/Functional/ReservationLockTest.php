<?php

declare(strict_types=1);

use App\Booking\Command\Cancel;
use App\Booking\Command\Reserve;
use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\Status;
use App\Booking\Model\Table\ValueObject\TableId;
use App\Booking\Transaction\ReservationLock;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Assert;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Uid\Uuid;

function reservationLock(ContainerInterface $container): ReservationLock
{
    $lock = $container->get(ReservationLock::class);
    Assert::assertInstanceOf(ReservationLock::class, $lock);

    return $lock;
}

function reserveHandler(ContainerInterface $container): Reserve\Handler
{
    $handler = $container->get(Reserve\Handler::class);
    Assert::assertInstanceOf(Reserve\Handler::class, $handler);

    return $handler;
}

// Отдельное соединение пробует занять ключ без ожидания и освобождает его в конце запроса.
function canLockKey(Connection $probe, string $key): bool
{
    return (bool) $probe->fetchOne('SELECT pg_try_advisory_xact_lock(hashtextextended(?, 0))::int', [$key]);
}

function canLockTable(Connection $probe, Uuid $runId, TableId $tableId): bool
{
    return canLockKey($probe, reservationLockKey($runId->toRfc4122(), $tableId->restaurantId, $tableId->number));
}

it('holds only the requested table key and releases it on commit', function (): void {
    $container = bookingContainer();
    [$transaction, , $em] = persistenceServices($container);
    $lock = reservationLock($container);
    $probe = bookingConnection();
    $runId = Uuid::v4();
    $tableId = new TableId(1, 2);

    $transaction->run(static function () use ($lock, $probe, $runId, $tableId): void {
        $lock->lockTable($runId, $tableId);
        // Повторный захват в той же транзакции не ждёт и не освобождает ключ.
        $lock->lockTable($runId, $tableId);
        expect(canLockTable($probe, $runId, $tableId))->toBeFalse();
        expect(canLockTable($probe, Uuid::v4(), $tableId))->toBeTrue();
        expect(canLockTable($probe, $runId, new TableId(2, 2)))->toBeTrue();
        expect(canLockTable($probe, $runId, new TableId(1, 1)))->toBeTrue();
    });

    expect($em->getConnection()->isTransactionActive())->toBeFalse();
    expect(canLockTable($probe, $runId, $tableId))->toBeTrue();
});

it('locks a request key within its demo run', function (): void {
    $container = bookingContainer();
    [$transaction] = persistenceServices($container);
    $lock = reservationLock($container);
    $probe = bookingConnection();
    $runId = Uuid::v4();
    $requestId = Uuid::v4();
    $key = static fn (Uuid $run): string => sprintf('reservation-request:%s:%s', $run->toRfc4122(), $requestId->toRfc4122());

    $transaction->run(static function () use ($lock, $probe, $runId, $requestId, $key): void {
        $lock->lockRequest($runId, $requestId);
        expect(canLockKey($probe, $key($runId)))->toBeFalse();
        expect(canLockKey($probe, $key(Uuid::v4())))->toBeTrue();
    });
    expect(canLockKey($probe, $key($runId)))->toBeTrue();
});

it('refuses to lock outside a transaction', function (): void {
    $lock = reservationLock(bookingContainer());
    expect(static fn () => $lock->lockTable(Uuid::v4(), new TableId(1, 2)))->toThrow(LogicException::class);
    expect(static fn () => $lock->lockRequest(Uuid::v4(), Uuid::v4()))->toThrow(LogicException::class);
});

it('rolls back a flushed insert, releases the key and propagates the original failure', function (): void {
    $container = bookingContainer();
    [$transaction, $repository, $em] = persistenceServices($container);
    $lock = reservationLock($container);
    $probe = bookingConnection();
    $reservation = testReservation(table: storedTable($em));
    $failure = new RuntimeException('Failure after flush');
    try {
        $transaction->run(static function () use ($lock, $repository, $em, $reservation, $failure): never {
            $lock->lockTable($reservation->runId, $reservation->table->id());
            $repository->add($reservation);
            $em->flush();
            throw $failure;
        });
    } catch (RuntimeException $error) {
        Assert::assertSame($failure, $error);
    }

    expect($em->isOpen())->toBeFalse();
    expect($em->getConnection()->isTransactionActive())->toBeFalse();
    expect(canLockTable($probe, $reservation->runId, $reservation->table->id()))->toBeTrue();
    expect($probe->fetchOne('SELECT 1 FROM reservations WHERE id = ?', [$reservation->id->toRfc4122()]))->toBeFalse();
});

it('keeps the key locked when a nested transaction reacquires it and returns', function (): void {
    $container = bookingContainer();
    [$transaction] = persistenceServices($container);
    $lock = reservationLock($container);
    $probe = bookingConnection();
    $runId = Uuid::v4();
    $tableId = new TableId(1, 2);

    $transaction->run(static function () use ($transaction, $lock, $probe, $runId, $tableId): void {
        $lock->lockTable($runId, $tableId);
        $transaction->run(static fn () => $lock->lockTable($runId, $tableId));
        expect(canLockTable($probe, $runId, $tableId))->toBeFalse();
    });

    expect(canLockTable($probe, $runId, $tableId))->toBeTrue();
});

it('keeps the insert and the lock inside the outer transaction', function (bool $commit): void {
    $container = bookingContainer();
    $handler = reserveHandler($container);
    $writer = bookingConnection($container);
    $probe = bookingConnection();
    $runId = Uuid::v4();
    $tableId = new TableId(1, 2);
    $sql = 'SELECT 1 FROM reservations WHERE id = ?';

    $writer->beginTransaction();
    try {
        $reservation = $handler->handle(new Reserve\Command($runId, $tableId, testSlot(), Channel::Web));
        $params = [$reservation->id->toRfc4122()];

        // Сценарий завершён, но запись видна только автору, а ключ по-прежнему занят.
        expect($writer->fetchOne($sql, $params))->toBe(1);
        expect($probe->fetchOne($sql, $params))->toBeFalse();
        expect(canLockTable($probe, $runId, $tableId))->toBeFalse();

        if ($commit) {
            $writer->commit();
        }
    } finally {
        if ($writer->isTransactionActive()) {
            $writer->rollBack();
        }
    }

    expect(canLockTable($probe, $runId, $tableId))->toBeTrue();
    expect($probe->fetchOne($sql, $params))->toBe($commit ? 1 : false);
})->with([
    'commit' => [true],
    'rollback' => [false],
]);

it('keeps the time of the first cancellation when another one competes with it', function (): void {
    [$transaction, $repository, $em] = persistenceServices(bookingContainer());
    $reservation = testReservation(table: storedTable($em));
    $transaction->run(static fn () => $repository->add($reservation));
    $em->clear();
    $command = new Cancel\Command($reservation->runId, $reservation->id);

    $other = bookingContainer();
    bookingConnection($other)->executeStatement("SET lock_timeout = '100ms'");
    $competitor = $other->get(Cancel\Handler::class);
    Assert::assertInstanceOf(Cancel\Handler::class, $competitor);

    // Обработчик спрашивает время, когда бронь уже загружена. В этот момент вмешивается вторая отмена.
    $clock = new class ($competitor, $command) implements ClockInterface {
        public ?string $competitorError = null;

        public function __construct(private readonly Cancel\Handler $competitor, private readonly Cancel\Command $command)
        {
        }

        #[Override]
        public function now(): DateTimeImmutable
        {
            try {
                $this->competitor->handle($this->command);
            } catch (Throwable $error) {
                Assert::assertInstanceOf(DriverException::class, $error);
                $this->competitorError = $error->getSQLState();
            }

            return new DateTimeImmutable('2030-01-02T00:00:00Z');
        }
    };
    (new Cancel\Handler($transaction, $repository, $clock))->handle($command);
    expect($clock->competitorError)->toBe('55P03');

    $repeated = bookingContainer()->get(Cancel\Handler::class);
    Assert::assertInstanceOf(Cancel\Handler::class, $repeated);
    expect($repeated->handle($command)->updatedAt)->toEqual(new DateTimeImmutable('2030-01-02T00:00:00Z'));
});

it('requires a new EntityManager after an outer rollback', function (): void {
    $container = bookingContainer();
    [, , $em] = persistenceServices($container);
    $reserve = reserveHandler($container);
    $cancel = $container->get(Cancel\Handler::class);
    Assert::assertInstanceOf(Cancel\Handler::class, $cancel);
    $command = new Reserve\Command(Uuid::v4(), new TableId(1, 2), testSlot(), Channel::Web, Uuid::v4());
    $reservation = $reserve->handle($command);

    $db = $em->getConnection();
    $db->beginTransaction();
    try {
        $cancel->handle(new Cancel\Command($command->runId, $reservation->id));
    } finally {
        $db->rollBack();
    }

    expect(bookingConnection()->fetchOne('SELECT status FROM reservations WHERE id = ?', [$reservation->id->toRfc4122()]))
        ->toBe('active');

    // Ограничение Doctrine: запрос идёт в БД, но уже загруженный объект не обновляется.
    expect($em->isOpen())->toBeTrue();
    $stale = $reserve->handle($command);
    Assert::assertSame($reservation, $stale);
    expect($stale->status)->toBe(Status::Cancelled);

    // Владелец внешней транзакции закрывает прежний EntityManager и собирает сервисы заново.
    $em->close();
    $fresh = reserveHandler(bookingContainer())->handle($command);
    expect($fresh->id->equals($reservation->id))->toBeTrue();
    expect($fresh->status)->toBe(Status::Active);
});
