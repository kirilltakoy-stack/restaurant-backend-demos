<?php

declare(strict_types=1);

namespace App\UI\Http\Request\V1\Booking;

use App\Booking\Model\Reservation\Channel;
use App\Booking\Model\Reservation\ValueObject\TimeSlot;
use App\Booking\Model\Table\ValueObject\TableId;
use App\UI\Http\Request\RequestData;
use App\UI\Http\Request\TimeSlotFactory;
use App\UI\Http\Validation\DateTimeFormat;
use App\UI\Http\Validation\DateTimeString;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(
    schema: 'Reserve',
    description: 'Идентификаторы передаются целыми числами JSON без кавычек и дробной части.',
    required: ['restaurantId', 'tableId', 'start', 'end', 'channel'],
    type: 'object',
)]
final readonly class ReserveRequest implements RequestData
{
    public function __construct(
        #[OA\Property(type: 'integer', example: 1, maximum: TableId::MAX_ID, minimum: TableId::MIN_ID)]
        public int $restaurantId,
        #[OA\Property(type: 'integer', example: 2, maximum: TableId::MAX_ID, minimum: TableId::MIN_ID)]
        public int $tableId,
        // Порядок полей задаёт порядок ошибок: канал проверяется раньше дат.
        #[OA\Property(type: 'string', example: Channel::Web->value, enum: Channel::class)]
        public Channel $channel,
        // Пропущенную дату отклонит валидатор: пустая строка не проходит DateTimeString.
        #[OA\Property(type: 'string', format: 'date-time', pattern: DateTimeFormat::PATTERN, example: '2035-01-01T18:00:00Z')]
        #[DateTimeString]
        public string $start = '',
        #[OA\Property(type: 'string', format: 'date-time', pattern: DateTimeFormat::PATTERN, example: '2035-01-01T20:00:00Z')]
        #[DateTimeString]
        public string $end = '',
    ) {
    }

    public function tableId(): TableId
    {
        return new TableId(restaurantId: $this->restaurantId, number: $this->tableId);
    }

    /** Вызывать после RequestMapper::validate(). */
    public function slot(): TimeSlot
    {
        return TimeSlotFactory::fromStrings($this->start, $this->end);
    }

    #[Override]
    public static function typeError(string $field): string
    {
        return match ($field) {
            'channel' => 'Неизвестный канал бронирования.',
            'start', 'end' => DateTimeString::FORMAT_ERROR,
            default => 'Передайте restaurantId и tableId как целые числа.',
        };
    }
}
