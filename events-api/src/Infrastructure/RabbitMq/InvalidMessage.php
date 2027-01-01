<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

use RuntimeException;

/**
 * Сообщение нарушает контракт. Повторная доставка его не исправит.
 */
final class InvalidMessage extends RuntimeException
{
}
