<?php

declare(strict_types=1);

namespace App\Loyalty\Model\Accrual;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;

/**
 * Баллы гостя за одну оплату. Сумму храним, чтобы отличить повтор события от конфликта.
 */
final readonly class Accrual
{
    // Один балл за каждые полные 100 ₽. Сумма хранится в копейках.
    private const int AMOUNT_PER_POINT = 10_000;

    public int $points;

    public function __construct(
        public Uuid $paymentId,
        public Uuid $guestId,
        public int $amount,
        public Currency $currency,
        public DateTimeImmutable $createdAt,
    ) {
        $this->points = intdiv($amount, self::AMOUNT_PER_POINT);
    }

    /**
     * Время начисления не сравниваем: при повторной доставке оно всегда другое.
     * Валюту тоже: сейчас она одна, сообщения с другими отклоняются при чтении. При добавлении следующей нужно
     * учесть валюту в сравнении и пересмотреть расчёт баллов.
     */
    public function hasSameDetails(self $other): bool
    {
        return $this->paymentId->equals($other->paymentId)
            && $this->guestId->equals($other->guestId)
            && $this->amount === $other->amount;
    }
}
