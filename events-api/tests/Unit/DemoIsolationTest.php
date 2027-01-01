<?php

declare(strict_types=1);

use App\Demo\Fetcher\RunFetcher;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Step;
use App\Demo\Repository\RunRepository;
use App\Infrastructure\RabbitMq\OrderPaidJson;
use App\Payment\Event\PaymentRegistered;
use App\Payment\Model\Payment\Payment;
use App\Payment\Outbox\Outbox;
use App\Payment\Repository\PaymentRepository;
use App\Shared\Transaction\Transaction;
use App\UI\Amqp\Demo\DeadLetterListener;
use App\UI\Amqp\OrderPaidListener;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PhpAmqpLib\Message\AMQPMessage;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Uid\Uuid;

final class PaymentsInMemory implements PaymentRepository, Transaction
{
    /** @var array<string, Payment> */
    public array $payments = [];

    #[Override]
    public function add(Payment $payment): bool
    {
        $id = $payment->eventId->toRfc4122();
        if (isset($this->payments[$id])) {
            return false;
        }
        $this->payments[$id] = $payment;

        return true;
    }

    #[Override]
    public function run(callable $operation): mixed
    {
        return $operation();
    }

    #[Override]
    public function get(Uuid $eventId): Payment
    {
        return $this->payments[$eventId->toRfc4122()] ?? throw new RuntimeException('Payment does not exist.');
    }
}

/** @return array{payments: int, responses: list<string>, warnings: int} */
function receiveOrderPaid(RunRepository $runs, RunFetcher $fetcher): array
{
    $payments = new PaymentsInMemory();
    $log = new TestHandler();
    $container = eventsContainer();
    $container->set(PaymentRepository::class, $payments);
    $container->set(Outbox::class, new class () implements Outbox {
        #[Override]
        public function add(PaymentRegistered $event): void
        {
        }
    });
    $container->set(Transaction::class, $payments);
    $container->set(RunRepository::class, $runs);
    $container->set(RunFetcher::class, $fetcher);
    $container->set(LoggerInterface::class, new Logger('test', [$log]));

    $channel = new RecordingChannel();
    $message = new AMQPMessage((new OrderPaidJson())->encode(testEvent()), ['message_id' => Uuid::v7()->toRfc4122()]);
    $message->setChannel($channel);
    $message->setDeliveryInfo(1, false, 'orders', 'order.paid');
    service(OrderPaidListener::class, $container)->receive($message);

    return ['payments' => count($payments->payments), 'responses' => $channel->responses, 'warnings' => count($log->getRecords())];
}

it('registers and acknowledges the payment when a journal step fails', function (Step $step): void {
    expect(receiveOrderPaid(brokenJournal($step), scenarioFetcher(Scenario::Normal)))
        ->toBe(['payments' => 1, 'responses' => ['ack'], 'warnings' => 1]);
})->with([Step::Delivered, Step::Committed, Step::AckSent]);

it('registers and acknowledges the payment when the scenario cannot be read', function (): void {
    expect(receiveOrderPaid(brokenJournal(), scenarioFetcher(new RuntimeException('private detail'))))
        ->toBe(['payments' => 1, 'responses' => ['ack'], 'warnings' => 2]);
});

it('registers and acknowledges the payment when the whole journal is unavailable', function (): void {
    expect(receiveOrderPaid(brokenJournal(...Step::cases()), scenarioFetcher(new RuntimeException())))
        ->toBe(['payments' => 1, 'responses' => ['ack'], 'warnings' => 5]);
});

it('acknowledges a dead letter only after it is recorded', function (): void {
    $container = eventsContainer();
    $container->set(LoggerInterface::class, new NullLogger());
    $container->set(RunRepository::class, brokenJournal(Step::DeadLettered));
    $container->set(RunFetcher::class, scenarioFetcher(Scenario::Normal));
    $channel = new RecordingChannel();
    $message = new AMQPMessage('{}', ['message_id' => Uuid::v7()->toRfc4122()]);
    $message->setChannel($channel);
    $message->setDeliveryInfo(1, false, 'payments.dead-letter', 'order.paid.demo');

    $listener = service(DeadLetterListener::class, $container);
    $failure = null;
    try {
        $listener->receive($message);
    } catch (RuntimeException $exception) {
        $failure = $exception;
    }
    assert($failure instanceof RuntimeException);
    expect($channel->responses)->toBe([]);

    $listener->failed($message, $failure);
    expect($channel->responses)->toBe(['return']);
});

it('acknowledges and logs a dead letter of an unknown publication', function (): void {
    $log = new TestHandler();
    $container = eventsContainer();
    $container->set(LoggerInterface::class, new Logger('test', [$log]));
    $container->set(RunRepository::class, brokenJournal(Step::DeadLettered));
    $container->set(RunFetcher::class, scenarioFetcher(null));
    $channel = new RecordingChannel();
    $message = new AMQPMessage('{}', ['message_id' => Uuid::v7()->toRfc4122()]);
    $message->setChannel($channel);
    $message->setDeliveryInfo(1, false, 'payments.dead-letter', 'order.paid.demo');

    service(DeadLetterListener::class, $container)->receive($message);
    expect($channel->responses)->toBe(['ack']);
    expect($log->hasWarningThatContains('does not belong to any run'))->toBeTrue();
});
