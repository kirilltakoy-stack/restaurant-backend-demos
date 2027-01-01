<?php

declare(strict_types=1);

namespace App\Booking\Query;

use App\Booking\Exception\BookingNotFound;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Repository\ReservationRepository;
use Symfony\Component\Uid\Uuid;

final readonly class ViewReservationQuery
{
    public function __construct(private ReservationRepository $reservationRepository)
    {
    }

    /**
     * @throws BookingNotFound
     */
    public function execute(Uuid $runId, Uuid $id): Reservation
    {
        return $this->reservationRepository->get(runId: $runId, id: $id);
    }
}
