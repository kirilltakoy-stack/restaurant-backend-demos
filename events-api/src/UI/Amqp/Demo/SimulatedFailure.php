<?php

declare(strict_types=1);

namespace App\UI\Amqp\Demo;

use RuntimeException;

/**
 * Сбой по сценарию демонстрации. Дальше он обрабатывается как любая настоящая ошибка.
 */
final class SimulatedFailure extends RuntimeException
{
}
