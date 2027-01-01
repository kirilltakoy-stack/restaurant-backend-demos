<?php

declare(strict_types=1);

namespace App\Loyalty\Command\AccruePoints;

use App\Loyalty\Model\Accrual\Currency;
use Symfony\Component\Uid\Uuid;

final readonly class Command
{
    /** @param ?Uuid $guestId null, если касса не знала гостя */
    public function __construct(
        public Uuid $paymentId,
        public int $amount,
        public Currency $currency,
        public ?Uuid $guestId,
    ) {
    }
}
