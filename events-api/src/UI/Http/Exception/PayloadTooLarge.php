<?php

declare(strict_types=1);

namespace App\UI\Http\Exception;

use RuntimeException;

final class PayloadTooLarge extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Тело запроса слишком большое.');
    }
}
