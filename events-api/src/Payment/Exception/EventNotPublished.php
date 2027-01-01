<?php

declare(strict_types=1);

namespace App\Payment\Exception;

use App\Shared\Exception\Unavailable;

/**
 * Брокер не подтвердил приём события. При таймауте оно всё же могло попасть в очередь,
 * поэтому отправитель повторяет запрос с тем же идентификатором события.
 */
final class EventNotPublished extends Unavailable
{
}
