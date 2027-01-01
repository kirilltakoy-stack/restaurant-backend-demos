<?php

declare(strict_types=1);

namespace App\Booking\Command\Reserve;

use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\ValueObject\TableId;
use Symfony\Component\Uid\Uuid;

final readonly class Command
{
    public function __construct(
        public Uuid $runId,
        public TableId $tableId,
        public TimeSlot $slot,
        public Channel $channel,
        public ?Uuid $requestId = null,
    ) {
    }
}
