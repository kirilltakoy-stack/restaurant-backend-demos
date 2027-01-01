<?php

declare(strict_types=1);

namespace App\Loyalty\Repository;

use App\Loyalty\Model\Accrual\Accrual;
use Symfony\Component\Uid\Uuid;

interface AccrualRepository
{
    /**
     * Сохраняет начисление, если за эту оплату его ещё нет. Безопасно при одновременных вызовах.
     *
     * @return bool false, если начисление за эту оплату уже сохранено
     */
    public function add(Accrual $accrual): bool;

    public function get(Uuid $paymentId): Accrual;
}
