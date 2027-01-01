<?php

declare(strict_types=1);

namespace App\Booking\Command\Cancel;

use App\Booking\Exception\BookingNotFound;
use App\Booking\Exception\VisitFinished;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Repository\ReservationRepository;
use App\Shared\Transaction\Transaction;
use Psr\Clock\ClockInterface;

final readonly class Handler
{
    public function __construct(
        private Transaction $transaction,
        private ReservationRepository $reservationRepository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws BookingNotFound
     * @throws VisitFinished
     */
    public function handle(Command $command): Reservation
    {
        return $this->transaction->run(function () use ($command): Reservation {
            $reservation = $this->reservationRepository->getForUpdate(runId: $command->runId, id: $command->id);
            $reservation->cancel($this->clock->now());

            return $reservation;
        });
    }
}
