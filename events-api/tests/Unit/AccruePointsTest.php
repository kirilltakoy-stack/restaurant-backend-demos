<?php

declare(strict_types=1);

use App\Demo\Model\Run\Step;
use App\Demo\Repository\RunRepository;
use App\Infrastructure\Payment\Outbox\PaymentRegisteredJson;
use App\Infrastructure\RabbitMq\InvalidMessage;
use App\Infrastructure\RabbitMq\PaymentRegisteredReader;
use App\Loyalty\Command\AccruePoints\Command;
use App\Loyalty\Model\Accrual\Accrual;
use App\Loyalty\Model\Accrual\Currency;
use App\Loyalty\Repository\AccrualRepository;
use App\Payment\Event\PaymentRegistered;
use App\Payment\Model\Payment\Payment;
use App\UI\Amqp\PaymentRegisteredListener;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

function registeredPayment(?Uuid $guestId, ?Uuid $paymentId = null, int $amount = 159_900): string
{
    $event = testEvent($paymentId, $amount, $guestId);

    return (new PaymentRegisteredJson())->encode(new PaymentRegistered(Uuid::v7(), new Payment(
        eventId: $event->eventId,
        orderNumber: $event->orderNumber,
        amount: $event->amount,
        occurredAt: $event->occurredAt,
        createdAt: new DateTimeImmutable(),
        guestId: $event->guestId,
    )));
}

final class AccrualsInMemory implements AccrualRepository
{
    /** @var array<string, Accrual> */
    public array $accruals = [];

    #[Override]
    public function add(Accrual $accrual): bool
    {
        $id = $accrual->paymentId->toRfc4122();
        if (isset($this->accruals[$id])) {
            return false;
        }
        $this->accruals[$id] = $accrual;

        return true;
    }

    #[Override]
    public function get(Uuid $paymentId): Accrual
    {
        return $this->accruals[$paymentId->toRfc4122()] ?? throw new RuntimeException('Accrual does not exist.');
    }
}

/**
 * @param list<string> $bodies
 * @return array{responses: list<string>, points: list<int>}
 */
function receivePaymentRegistered(array $bodies): array
{
    $accruals = new AccrualsInMemory();
    $container = eventsContainer();
    $container->set(AccrualRepository::class, $accruals);
    $container->set(LoggerInterface::class, new NullLogger());
    $listener = service(PaymentRegisteredListener::class, $container);
    $channel = new RecordingChannel();
    foreach ($bodies as $body) {
        $message = new AMQPMessage($body);
        $message->setChannel($channel);
        $message->setDeliveryInfo(1, false, 'payments.events', 'payment.registered');
        $listener->receive($message);
    }

    return ['responses' => $channel->responses, 'points' => array_column($accruals->accruals, 'points')];
}

it('gives one point for every full 100 rubles', function (int $amount, int $points): void {
    $accrual = new Accrual(Uuid::v7(), Uuid::v7(), $amount, Currency::Rub, new DateTimeImmutable());

    expect($accrual->points)->toBe($points);
})->with([[1, 0], [9_999, 0], [10_000, 1], [19_999, 1], [159_900, 15]]);

it('acknowledges a repeated event without a second accrual', function (): void {
    $body = registeredPayment(Uuid::v7());

    expect(receivePaymentRegistered([$body, $body]))->toBe(['responses' => ['ack', 'ack'], 'points' => [15]]);
});

it('acknowledges a payment of an unknown guest without an accrual', function (): void {
    expect(receivePaymentRegistered([registeredPayment(null)]))->toBe(['responses' => ['ack'], 'points' => []]);
});

it('rejects the same payment with other data', function (bool $sameGuest, int $amount): void {
    $paymentId = Uuid::v7();
    $guestId = Uuid::v7();
    $bodies = [registeredPayment($guestId, $paymentId), registeredPayment($sameGuest ? $guestId : Uuid::v7(), $paymentId, $amount)];

    expect(receivePaymentRegistered($bodies))->toBe(['responses' => ['ack', 'reject'], 'points' => [15]]);
})->with(['other guest' => [false, 159_900], 'other amount, same points' => [true, 159_901]]);

it('rejects an unsupported currency before an accrual', function (): void {
    $body = str_replace('"RUB"', '"USD"', registeredPayment(Uuid::v7()), $replaced);

    expect($replaced)->toBe(1);
    expect(receivePaymentRegistered([$body]))->toBe(['responses' => ['reject'], 'points' => []]);
});

it('accrues points when the whole journal is unavailable', function (): void {
    $accruals = new AccrualsInMemory();
    $container = eventsContainer();
    $container->set(AccrualRepository::class, $accruals);
    $container->set(RunRepository::class, brokenJournal(...Step::cases()));
    $container->set(LoggerInterface::class, new NullLogger());
    $channel = new RecordingChannel();
    $message = new AMQPMessage(registeredPayment(Uuid::v7()), ['message_id' => Uuid::v7()->toRfc4122()]);
    $message->setChannel($channel);
    $message->setDeliveryInfo(1, false, 'payments.events', 'payment.registered');
    service(PaymentRegisteredListener::class, $container)->receive($message);

    expect($channel->responses)->toBe(['ack']);
    expect(array_column($accruals->accruals, 'points'))->toBe([15]);
});

it('reads the message written by payments', function (): void {
    $paymentId = Uuid::v7();
    $guestId = Uuid::v7();

    expect((new PaymentRegisteredReader())->read(registeredPayment($guestId, $paymentId)))
        ->toEqual(new Command($paymentId, 159_900, Currency::Rub, $guestId));
});

it('rejects a message that breaks the contract', function (string $json): void {
    expect(static fn (): Command => (new PaymentRegisteredReader())->read($json))->toThrow(InvalidMessage::class);
})->with([
    'broken JSON' => ['{'],
    'not an object' => ['1'],
    'no payment' => ['{"amount":1,"currency":"RUB"}'],
    'zero amount' => ['{"paymentId":"019b52ab-1442-7000-8000-000000000001","amount":0,"currency":"RUB"}'],
    'text amount' => ['{"paymentId":"019b52ab-1442-7000-8000-000000000001","amount":"1","currency":"RUB"}'],
    'unknown currency' => ['{"paymentId":"019b52ab-1442-7000-8000-000000000001","amount":1,"currency":"USD"}'],
    'invalid guest' => ['{"paymentId":"019b52ab-1442-7000-8000-000000000001","amount":1,"currency":"RUB","guestId":"1"}'],
]);
