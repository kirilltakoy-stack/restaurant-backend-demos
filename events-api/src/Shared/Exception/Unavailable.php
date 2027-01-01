<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use RuntimeException;

/**
 * Временный сбой внешней системы: запрос можно повторить позже.
 *
 * Клиент получает общий ответ 503. Текст исключения остаётся на сервере.
 */
abstract class Unavailable extends RuntimeException
{
}
