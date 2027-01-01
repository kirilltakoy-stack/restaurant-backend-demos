<?php

declare(strict_types=1);

namespace App\Payment\Exception;

use App\Shared\Exception\InvalidValue;

/**
 * XML-уведомление кассы не соответствует формату.
 */
final class InvalidNotification extends InvalidValue
{
}
