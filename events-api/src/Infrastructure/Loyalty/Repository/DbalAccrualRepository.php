<?php

declare(strict_types=1);

namespace App\Infrastructure\Loyalty\Repository;

use App\Infrastructure\Persistence\DatabaseTime;
use App\Loyalty\Model\Accrual\Accrual;
use App\Loyalty\Model\Accrual\Currency;
use App\Loyalty\Repository\AccrualRepository;
use Doctrine\DBAL\Connection;
use Override;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final readonly class DbalAccrualRepository implements AccrualRepository
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function add(Accrual $accrual): bool
    {
        $inserted = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO loyalty_accruals (payment_id, guest_id, amount, currency, points, created_at)
                VALUES (:payment_id, :guest_id, :amount, :currency, :points, :created_at)
                ON CONFLICT (payment_id) DO NOTHING
                SQL,
            [
                'payment_id' => $accrual->paymentId->toRfc4122(),
                'guest_id' => $accrual->guestId->toRfc4122(),
                'amount' => $accrual->amount,
                'currency' => $accrual->currency->value,
                'points' => $accrual->points,
                'created_at' => DatabaseTime::format($accrual->createdAt),
            ],
        );

        return $inserted === 1;
    }

    #[Override]
    public function get(Uuid $paymentId): Accrual
    {
        /** @var array{guest_id: string, amount: int, currency: string, created_at: string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT guest_id, amount, currency, created_at FROM loyalty_accruals WHERE payment_id = :payment_id',
            ['payment_id' => $paymentId->toRfc4122()],
        );
        if ($row === false) {
            throw new RuntimeException('Accrual does not exist.');
        }

        return new Accrual(
            paymentId: $paymentId,
            guestId: Uuid::fromString($row['guest_id']),
            amount: $row['amount'],
            currency: Currency::from($row['currency']),
            createdAt: DatabaseTime::parse($row['created_at']),
        );
    }
}
