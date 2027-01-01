<?php

declare(strict_types=1);

namespace App\Demo\Sender;

use App\Shared\Exception\Unavailable;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Неисправный отправитель: публикует сообщения в обход проверок сервиса.
 */
interface FaultySender
{
    /**
     * Отправляет событие об оплате без номера заказа.
     *
     * @throws Unavailable
     */
    public function sendIncompleteEvent(Uuid $eventId, DateTimeImmutable $paidAt, Uuid $publicationId): void;
}
