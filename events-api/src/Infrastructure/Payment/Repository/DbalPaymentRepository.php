<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Repository;

use App\Infrastructure\Persistence\DatabaseTime;
use App\Payment\Model\Payment\Payment;
use App\Payment\Model\Payment\ValueObject\Currency;
use App\Payment\Model\Payment\ValueObject\Money;
use App\Payment\Model\Payment\ValueObject\OrderNumber;
use App\Payment\Repository\PaymentRepository;
use Doctrine\DBAL\Connection;
use Override;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final readonly class DbalPaymentRepository implements PaymentRepository
{
    public function __construct(private Connection $connection)
    {
    }

    #[Override]
    public function add(Payment $payment): bool
    {
        // Одновременную вставку того же события PostgreSQL задержит до завершения первой.
        $inserted = $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO payments (event_id, order_number, amount, currency, occurred_at, created_at, guest_id)
                VALUES (:event_id, :order_number, :amount, :currency, :occurred_at, :created_at, :guest_id)
                ON CONFLICT (event_id) DO NOTHING
                SQL,
            [
                'event_id' => $payment->eventId->toRfc4122(),
                'order_number' => $payment->orderNumber->value,
                'amount' => $payment->amount->amount,
                'currency' => $payment->amount->currency->value,
                'occurred_at' => DatabaseTime::format($payment->occurredAt),
                'created_at' => DatabaseTime::format($payment->createdAt),
                'guest_id' => $payment->guestId?->toRfc4122(),
            ],
        );

        return $inserted === 1;
    }

    #[Override]
    public function get(Uuid $eventId): Payment
    {
        /** @var array{order_number: int, amount: int, currency: string, occurred_at: string, created_at: string, guest_id: ?string}|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT order_number, amount, currency, occurred_at, created_at, guest_id FROM payments WHERE event_id = :event_id',
            ['event_id' => $eventId->toRfc4122()],
        );
        if ($row === false) {
            throw new RuntimeException('Payment does not exist.');
        }

        return new Payment(
            eventId: $eventId,
            orderNumber: new OrderNumber($row['order_number']),
            amount: new Money($row['amount'], Currency::from($row['currency'])),
            occurredAt: DatabaseTime::parse($row['occurred_at']),
            createdAt: DatabaseTime::parse($row['created_at']),
            guestId: $row['guest_id'] === null ? null : Uuid::fromString($row['guest_id']),
        );
    }
}
