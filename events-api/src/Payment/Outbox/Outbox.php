<?php

declare(strict_types=1);

namespace App\Payment\Outbox;

use App\Payment\Event\PaymentRegistered;

/**
 * События, которые нужно опубликовать после сохранения оплаты.
 */
interface Outbox
{
    /**
     * Вызывается в той же транзакции, что и запись оплаты: событие появится, только если оплата сохранена.
     */
    public function add(PaymentRegistered $event): void;
}
