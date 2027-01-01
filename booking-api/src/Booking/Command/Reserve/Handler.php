<?php

declare(strict_types=1);

namespace App\Booking\Command\Reserve;

use App\Booking\Exception\BookingNotAllowed;
use App\Booking\Exception\RequestMismatch;
use App\Booking\Exception\SlotUnavailable;
use App\Booking\Exception\TableNotFound;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Repository\ReservationRepository;
use App\Booking\Repository\TableRepository;
use App\Booking\Specification\BookableSlotSpecification;
use App\Booking\Transaction\ReservationLock;
use App\Shared\Transaction\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

final readonly class Handler
{
    public function __construct(
        private Transaction $transaction,
        private ReservationLock $lock,
        private ReservationRepository $reservationRepository,
        private TableRepository $tableRepository,
        private BookableSlotSpecification $bookableSlot,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Повтор с тем же ключом возвращает ранее созданную бронь в текущем состоянии.
     *
     * @throws BookingNotAllowed
     * @throws RequestMismatch
     * @throws SlotUnavailable
     * @throws TableNotFound
     */
    public function handle(Command $command): Reservation
    {
        return $this->transaction->run(
            fn (): Reservation => $this->findPrevious($command) ?? $this->create($command),
        );
    }

    private function findPrevious(Command $command): ?Reservation
    {
        if (!$command->requestId instanceof Uuid) {
            return null;
        }

        // При первой попытке строки ещё нет, поэтому блокируем сам ключ до поиска.
        $this->lock->lockRequest($command->runId, $command->requestId);
        $existing = $this->reservationRepository->findByRequest($command->runId, $command->requestId);
        if ($existing instanceof Reservation && !$existing->matches($command->tableId, $command->slot, $command->channel)) {
            throw new RequestMismatch('Ключ уже использован для другой заявки.');
        }

        return $existing;
    }

    private function create(Command $command): Reservation
    {
        if (!$this->bookableSlot->isSatisfiedBy($command->slot)) {
            throw new BookingNotAllowed('Начало брони не может быть в прошлом, а длительность должна быть от 30 минут до 12 часов.');
        }

        $reservation = new Reservation(
            id: Uuid::v7(),
            runId: $command->runId,
            table: $this->tableRepository->get($command->tableId),
            slot: $command->slot,
            channel: $command->channel,
            createdAt: $this->clock->now(),
            requestId: $command->requestId,
        );

        $this->lock->lockTable($command->runId, $command->tableId);
        $this->reservationRepository->add($reservation);

        return $reservation;
    }
}
