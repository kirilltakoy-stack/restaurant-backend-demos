<?php

declare(strict_types=1);

namespace App\Booking\Repository;

use App\Booking\Exception\BookingNotFound;
use App\Booking\Model\Reservation\Reservation;
use Symfony\Component\Uid\Uuid;

interface ReservationRepository
{
    /**
     * Запись попадает в базу при завершении транзакции сценария.
     */
    public function add(Reservation $reservation): void;

    public function findByRequest(Uuid $runId, Uuid $requestId): ?Reservation;

    /**
     * @throws BookingNotFound
     */
    public function get(Uuid $runId, Uuid $id): Reservation;

    /**
     * Загружает бронь, чтобы её изменить. До конца транзакции другие изменения этой брони ждут.
     * Вызывать до любого другого чтения этой брони: уже загруженный объект не обновится.
     *
     * @throws BookingNotFound
     */
    public function getForUpdate(Uuid $runId, Uuid $id): Reservation;
}
