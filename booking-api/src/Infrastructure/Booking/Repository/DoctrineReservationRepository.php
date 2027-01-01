<?php

declare(strict_types=1);

namespace App\Infrastructure\Booking\Repository;

use App\Booking\Exception\BookingNotFound;
use App\Booking\Model\Reservation\Reservation;
use App\Booking\Repository\ReservationRepository;
use App\Infrastructure\Persistence\Doctrine\AbstractRepository;
use Doctrine\DBAL\LockMode;
use Override;
use Symfony\Component\Uid\Uuid;

/** @extends AbstractRepository<Reservation> */
final readonly class DoctrineReservationRepository extends AbstractRepository implements ReservationRepository
{
    #[Override]
    public function add(Reservation $reservation): void
    {
        $this->persist($reservation);
    }

    #[Override]
    public function findByRequest(Uuid $runId, Uuid $requestId): ?Reservation
    {
        return $this->entities()
            ->findOneBy(['runId' => $runId, 'requestId' => $requestId]);
    }

    #[Override]
    public function get(Uuid $runId, Uuid $id): Reservation
    {
        return $this->entities()
            ->findOneBy(['runId' => $runId, 'id' => $id])
            ?? throw new BookingNotFound('Бронирование не найдено.');
    }

    #[Override]
    public function getForUpdate(Uuid $runId, Uuid $id): Reservation
    {
        /** @var Reservation|null $reservation */
        $reservation = $this->entities()->createQueryBuilder('r')
            ->where('r.runId = :runId')
            ->andWhere('r.id = :id')
            ->setParameter('runId', $runId, Uuid::class)
            ->setParameter('id', $id, Uuid::class)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();

        return $reservation ?? throw new BookingNotFound('Бронирование не найдено.');
    }

    #[Override]
    protected function modelClass(): string
    {
        return Reservation::class;
    }
}
