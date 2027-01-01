<?php

declare(strict_types=1);

namespace App\Payment\Notification;

use App\Payment\Event\OrderPaid;
use App\Payment\Exception\InvalidNotification;
use App\Payment\Exception\InvalidPayment;

/**
 * Читает событие из XML-уведомления кассы.
 */
interface OrderPaidReader
{
    /**
     * @throws InvalidNotification
     * @throws InvalidPayment
     */
    public function read(string $xml): OrderPaid;
}
