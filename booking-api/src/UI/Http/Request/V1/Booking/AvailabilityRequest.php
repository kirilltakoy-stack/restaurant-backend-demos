<?php

declare(strict_types=1);

namespace App\UI\Http\Request\V1\Booking;

use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\ValueObject\RestaurantId;
use App\Booking\Model\Table\ValueObject\TableId;
use App\UI\Http\Exception\InvalidInput;
use App\UI\Http\Request\RequestData;
use App\UI\Http\Request\TimeSlotFactory;
use App\UI\Http\Validation\DateTimeString;
use Override;

final readonly class AvailabilityRequest implements RequestData
{
    public function __construct(
        // Параметры строки запроса всегда приходят строками.
        public string $restaurantId,
        // Пропущенную дату отклонит валидатор: пустая строка не проходит DateTimeString.
        #[DateTimeString]
        public string $start = '',
        #[DateTimeString]
        public string $end = '',
    ) {
    }

    public function restaurantId(): RestaurantId
    {
        $id = filter_var($this->restaurantId, FILTER_VALIDATE_INT);
        if ($id === false) {
            throw new InvalidInput(TableId::ID_ERROR);
        }

        return new RestaurantId($id);
    }

    /** Вызывать после RequestMapper::validate(). */
    public function slot(): TimeSlot
    {
        return TimeSlotFactory::fromStrings($this->start, $this->end);
    }

    #[Override]
    public static function typeError(string $field): string
    {
        return $field === 'restaurantId' ? 'Ожидается числовой идентификатор.' : DateTimeString::FORMAT_ERROR;
    }
}
