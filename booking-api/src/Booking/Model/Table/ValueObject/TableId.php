<?php

declare(strict_types=1);

namespace App\Booking\Model\Table\ValueObject;

use App\Booking\Exception\InvalidId;

/**
 * Номер стола уникален только внутри ресторана, поэтому стол узнают по паре.
 */
final readonly class TableId
{
    // Оба идентификатора хранятся в PostgreSQL как integer.
    public const int MIN_ID = 1;
    public const int MAX_ID = 2_147_483_647;
    public const string ID_ERROR = 'Идентификатор должен быть положительным целым числом.';

    public int $restaurantId;

    public int $number;

    public function __construct(int $restaurantId, int $number)
    {
        foreach ([$restaurantId, $number] as $id) {
            if ($id < self::MIN_ID || $id > self::MAX_ID) {
                throw new InvalidId(self::ID_ERROR);
            }
        }

        $this->restaurantId = $restaurantId;
        $this->number = $number;
    }

    public function equals(self $other): bool
    {
        return $this->restaurantId === $other->restaurantId && $this->number === $other->number;
    }
}
