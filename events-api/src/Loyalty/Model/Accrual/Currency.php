<?php

declare(strict_types=1);

namespace App\Loyalty\Model\Accrual;

/**
 * Валюты, за оплату в которых начисляются баллы.
 */
enum Currency: string
{
    case Rub = 'RUB';
}
