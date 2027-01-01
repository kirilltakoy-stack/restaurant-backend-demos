<?php

declare(strict_types=1);

namespace App\Loyalty\Command\AccruePoints;

use App\Loyalty\Model\Accrual\Accrual;
use App\Loyalty\Repository\AccrualRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

final readonly class Handler
{
    public function __construct(private AccrualRepository $accruals, private ClockInterface $clock)
    {
    }

    public function handle(Command $command): Outcome
    {
        if (!$command->guestId instanceof Uuid) {
            return Outcome::UnknownGuest;
        }

        $accrual = new Accrual(
            paymentId: $command->paymentId,
            guestId: $command->guestId,
            amount: $command->amount,
            currency: $command->currency,
            createdAt: $this->clock->now(),
        );
        if ($this->accruals->add($accrual)) {
            return Outcome::Accrued;
        }

        return $this->accruals->get($accrual->paymentId)->hasSameDetails($accrual) ? Outcome::Duplicate : Outcome::Conflict;
    }
}
