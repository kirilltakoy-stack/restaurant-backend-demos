<?php

declare(strict_types=1);

use App\Demo\Fetcher\RunFetcher;
use App\Demo\Model\Run\Run;
use App\Demo\Model\Run\Scenario;
use App\Demo\Model\Run\Step;
use App\Demo\Model\Run\StepRecord;
use App\Demo\Repository\RunRepository;
use App\Infrastructure\Payment\Outbox\EventPublisher;
use App\Infrastructure\Payment\Outbox\UnsentEvent;
use App\Infrastructure\RabbitMq\ConnectionFactory;
use App\Payment\Event\OrderPaid;
use App\Payment\Exception\EventNotPublished;
use App\Payment\Model\Payment\ValueObject\Currency;
use App\Payment\Model\Payment\ValueObject\Money;
use App\Payment\Model\Payment\ValueObject\OrderNumber;
use App\Payment\Publisher\OrderPaidPublisher;
use DI\Container;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use Symfony\Component\Uid\Uuid;

function eventsContainer(): Container
{
    // Прежние контейнеры ссылаются сами на себя и держат соединения с базой, пока их не соберёт PHP. Иначе опрос в цикле исчерпает лимит PostgreSQL.
    gc_collect_cycles();
    /** @var Container $container */
    $container = require dirname(__DIR__) . '/config/container.php';

    return $container;
}

/**
 * @template T of object
 * @param class-string<T> $class
 * @return T
 */
function service(string $class, ?Container $container = null): object
{
    $service = ($container ?? eventsContainer())->get($class);
    assert($service instanceof $class);

    return $service;
}

function testEvent(?Uuid $eventId = null, int $amount = 159_900, ?Uuid $guestId = null): OrderPaid
{
    return new OrderPaid(
        eventId: $eventId ?? Uuid::v7(),
        orderNumber: new OrderNumber(731),
        amount: new Money($amount, Currency::Rub),
        occurredAt: new DateTimeImmutable('2030-01-01T18:30:00Z'),
        guestId: $guestId,
    );
}

/** @param array<string, string> $changes */
function notificationXml(array $changes = []): string
{
    $xml = '';
    foreach ([...[
        'EventId' => '019b52ab-1442-7000-8000-000000000001',
        'OrderNumber' => '731',
        'Amount' => '159900',
        'Currency' => 'RUB',
        'OccurredAt' => '2026-12-29T18:30:00+03:00',
    ], ...$changes] as $name => $value) {
        $xml .= sprintf('<%1$s>%2$s</%1$s>', $name, $value);
    }

    return '<OrderPaid>' . $xml . '</OrderPaid>';
}

/**
 * Журнал, в котором не записываются указанные шаги.
 */
function brokenJournal(Step ...$failing): RunRepository
{
    return new readonly class (array_values($failing)) implements RunRepository {
        /** @param list<Step> $failing */
        public function __construct(private array $failing)
        {
        }

        #[Override]
        public function add(Run $run): void
        {
        }

        #[Override]
        public function addStep(StepRecord $record): void
        {
            if (in_array($record->step, $this->failing, true)) {
                throw new RuntimeException('Journal is unavailable.');
            }
        }
    };
}

function scenarioFetcher(Scenario|Throwable|null $result): RunFetcher
{
    return new readonly class ($result) implements RunFetcher {
        public function __construct(private Scenario|Throwable|null $result)
        {
        }

        #[Override]
        public function findScenario(Uuid $publicationId): ?Scenario
        {
            return $this->result instanceof Throwable ? throw $this->result : $this->result;
        }

        #[Override]
        public function findHistory(Uuid $id): null
        {
            return null;
        }
    };
}

/**
 * Издатель демонстрации: отклонённые сообщения попадут в payments.demo.dlq.
 */
function demoPublisher(): OrderPaidPublisher
{
    $publisher = eventsContainer()->get('demo.order_paid_publisher');
    assert($publisher instanceof OrderPaidPublisher);

    return $publisher;
}

/** @param Closure(UnsentEvent): void $publish */
function senderContainer(Closure $publish): Container
{
    $container = eventsContainer();
    $container->set(EventPublisher::class, new readonly class ($publish) implements EventPublisher {
        /** @param Closure(UnsentEvent): void $publish */
        public function __construct(private Closure $publish)
        {
        }

        #[Override]
        public function publish(UnsentEvent $event): void
        {
            ($this->publish)($event);
        }
    });

    return $container;
}

function unavailableBroker(): OrderPaidPublisher
{
    return new class () implements OrderPaidPublisher {
        #[Override]
        public function publish(OrderPaid $event, Uuid $publicationId): void
        {
            throw new EventNotPublished('Broker is unavailable.');
        }
    };
}

function acceptingBroker(): OrderPaidPublisher
{
    return new class () implements OrderPaidPublisher {
        #[Override]
        public function publish(OrderPaid $event, Uuid $publicationId): void
        {
        }
    };
}

function testRun(Scenario $scenario, ?DateTimeImmutable $createdAt = null): Run
{
    return new Run(
        id: Uuid::v7(),
        eventId: Uuid::v7(),
        scenario: $scenario,
        createdAt: $createdAt ?? new DateTimeImmutable(),
        publicationIds: array_map(Uuid::v7(...), range(1, $scenario->publications())),
    );
}

/**
 * Читает отдельную DLQ тестов. В ней нет чужих сообщений, поэтому остатки прежних прогонов можно подтверждать.
 */
function awaitDeadLetter(string $messageId, string $queue): AMQPMessage
{
    $connection = service(ConnectionFactory::class)->openForPublishing();
    try {
        $channel = $connection->channel();
        $deadline = microtime(true) + 20;
        do {
            $message = $channel->basic_get($queue);
            if (!$message instanceof AMQPMessage) {
                usleep(50_000);
                continue;
            }
            $message->ack();
            if ($message->has('message_id') && $message->get('message_id') === $messageId) {
                return $message;
            }
        } while (microtime(true) < $deadline);
    } finally {
        $connection->close();
    }

    throw new RuntimeException('Message did not reach the DLQ.');
}

function publishRaw(string $messageId, string $exchange, string $routingKey, string $body): void
{
    $connection = service(ConnectionFactory::class)->openForPublishing();
    $connection->channel()->basic_publish(new AMQPMessage($body, ['message_id' => $messageId]), $exchange, $routingKey);
    $connection->close();
}

final class RecordingChannel extends AMQPChannel
{
    /** @var list<string> */
    public array $responses = [];

    public function __construct()
    {
        // Соединение не нужно: тест проверяет только ответы брокеру.
    }

    #[Override]
    public function basic_ack($delivery_tag, $multiple = false): void
    {
        $this->responses[] = 'ack';
    }

    #[Override]
    public function basic_reject($delivery_tag, $requeue): void
    {
        $this->responses[] = 'reject';
    }

    #[Override]
    public function basic_nack($delivery_tag, $multiple = false, $requeue = false): void
    {
        $this->responses[] = $requeue ? 'return' : 'drop';
    }
}
