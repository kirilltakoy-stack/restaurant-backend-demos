<?php

declare(strict_types=1);

namespace App\Payment\Command\RegisterPayment;

use App\Payment\Event\PaymentRegistered;
use App\Payment\Model\Payment\Payment;
use App\Payment\Outbox\Outbox;
use App\Payment\Repository\PaymentRepository;
use App\Shared\Transaction\Transaction;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

final readonly class Handler
{
    public function __construct(
        private Transaction $transaction,
        private PaymentRepository $payments,
        private Outbox $outbox,
        private ClockInterface $clock,
    ) {
    }

    public function handle(Command $command): Outcome
    {
        $event = $command->event;
        $payment = new Payment(
            eventId: $event->eventId,
            orderNumber: $event->orderNumber,
            amount: $event->amount,
            occurredAt: $event->occurredAt,
            createdAt: $this->clock->now(),
            guestId: $event->guestId,
        );

        return $this->transaction->run(fn (): Outcome => $this->register($payment));
    }

    private function register(Payment $payment): Outcome
    {
        if ($this->payments->add($payment)) {
            $this->outbox->add(new PaymentRegistered(Uuid::v7(), $payment));

            return Outcome::Recorded;
        }

        return $this->payments->get($payment->eventId)->hasSameDetails($payment) ? Outcome::Duplicate : Outcome::Conflict;
    }
}
