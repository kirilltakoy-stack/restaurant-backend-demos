<?php

declare(strict_types=1);

namespace App\Payment\Model\Payment\ValueObject;

use App\Payment\Exception\InvalidPayment;

final readonly class OrderNumber
{
    public const int MAX_VALUE = 999_999_999;

    /**
     * @throws InvalidPayment
     */
    public function __construct(public int $value)
    {
        if ($value < 1 || $value > self::MAX_VALUE) {
            throw new InvalidPayment('Номер заказа вне допустимого диапазона.');
        }
    }
}
