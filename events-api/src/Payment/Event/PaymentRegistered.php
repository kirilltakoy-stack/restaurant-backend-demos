<?php

declare(strict_types=1);

namespace App\Payment\Event;

use App\Payment\Model\Payment\Payment;
use Symfony\Component\Uid\Uuid;

/**
 * Оплата впервые записана. Повторная публикация сохраняет идентификатор события.
 */
final readonly class PaymentRegistered
{
    public function __construct(public Uuid $id, public Payment $payment)
    {
    }
}
