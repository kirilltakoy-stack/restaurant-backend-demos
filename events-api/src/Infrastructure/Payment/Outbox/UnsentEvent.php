<?php

declare(strict_types=1);

namespace App\Infrastructure\Payment\Outbox;

use Symfony\Component\Uid\Uuid;

/**
 * Событие в том виде, в котором оно сохранено. Повторная публикация отправит те же данные.
 */
final readonly class UnsentEvent
{
    public function __construct(public Uuid $id, public string $type, public string $payload)
    {
    }
}
