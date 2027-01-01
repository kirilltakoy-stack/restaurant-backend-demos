<?php

declare(strict_types=1);

namespace App\Payment\Repository;

use App\Payment\Model\Payment\Payment;
use Symfony\Component\Uid\Uuid;

interface PaymentRepository
{
    /**
     * Сохраняет оплату, если её события ещё нет. Безопасно при одновременных вызовах.
     *
     * @return bool false, если оплата с таким событием уже сохранена
     */
    public function add(Payment $payment): bool;

    public function get(Uuid $eventId): Payment;
}
