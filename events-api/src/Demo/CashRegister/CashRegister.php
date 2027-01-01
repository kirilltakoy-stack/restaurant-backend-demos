<?php

declare(strict_types=1);

namespace App\Demo\CashRegister;

use App\Shared\Exception\Unavailable;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Учебная касса.
 */
interface CashRegister
{
    /**
     * Отправляет уведомление об оплате тем же путём, что и настоящая касса.
     * Повторный вызов с теми же событием и временем оплаты — повторная публикация.
     *
     * @throws Unavailable
     */
    public function reportPayment(Uuid $eventId, DateTimeImmutable $paidAt, Uuid $publicationId, ?Uuid $guestId = null): void;
}
