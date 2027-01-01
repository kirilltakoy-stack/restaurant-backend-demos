<?php

declare(strict_types=1);

namespace App\Payment\Model\Payment\ValueObject;

use App\Payment\Exception\InvalidPayment;

/**
 * Сумма в минимальных единицах валюты. Для рубля это копейки.
 */
final readonly class Money
{
    public const int MAX_AMOUNT = 99_999_999_999;

    /**
     * @throws InvalidPayment
     */
    public function __construct(public int $amount, public Currency $currency)
    {
        if ($amount < 1 || $amount > self::MAX_AMOUNT) {
            throw new InvalidPayment('Сумма оплаты вне допустимого диапазона.');
        }
    }
}
