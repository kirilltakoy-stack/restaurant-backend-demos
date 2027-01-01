<?php

declare(strict_types=1);

namespace App\Booking\Transaction;

use App\Booking\Model\Table\ValueObject\TableId;
use Symfony\Component\Uid\Uuid;

/**
 * Блокировки действуют до конца текущей транзакции. Порядок всегда один: сначала заявка, затем стол.
 */
interface ReservationLock
{
    public function lockRequest(Uuid $runId, Uuid $requestId): void;

    public function lockTable(Uuid $runId, TableId $tableId): void;
}
