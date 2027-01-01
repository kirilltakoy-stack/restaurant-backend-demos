<?php

declare(strict_types=1);

namespace App\Infrastructure\RabbitMq;

use App\Infrastructure\Payment\EventUuid;
use App\Loyalty\Command\AccruePoints\Command;
use App\Loyalty\Model\Accrual\Currency;
use JsonException;
use Symfony\Component\Uid\Uuid;

/**
 * Читает из сообщения payment.registered только то, что нужно для начисления баллов.
 */
final readonly class PaymentRegisteredReader
{
    /**
     * @throws InvalidMessage
     */
    public function read(string $json): Command
    {
        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidMessage('Message is not valid JSON.', previous: $exception);
        }
        if (!is_array($data)) {
            throw new InvalidMessage('Message is not a JSON object.');
        }

        $amount = $data['amount'] ?? null;
        if (!is_int($amount) || $amount < 1) {
            throw new InvalidMessage('Invalid amount.');
        }
        $currency = $data['currency'] ?? null;

        return new Command(
            paymentId: $this->uuid($data['paymentId'] ?? null) ?? throw new InvalidMessage('Invalid paymentId.'),
            amount: $amount,
            currency: (is_string($currency) ? Currency::tryFrom($currency) : null) ?? throw new InvalidMessage('Invalid currency.'),
            guestId: isset($data['guestId'])
                ? $this->uuid($data['guestId']) ?? throw new InvalidMessage('Invalid guestId.')
                : null,
        );
    }

    private function uuid(mixed $value): ?Uuid
    {
        return is_string($value) ? EventUuid::parse($value) : null;
    }
}
