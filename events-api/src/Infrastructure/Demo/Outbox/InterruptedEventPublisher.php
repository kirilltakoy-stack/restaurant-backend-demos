<?php

declare(strict_types=1);

namespace App\Infrastructure\Demo\Outbox;

use App\Demo\Journal\RunJournal;
use App\Demo\Model\Run\Step;
use App\Infrastructure\Payment\Outbox\EventPublisher;
use App\Infrastructure\Payment\Outbox\UnsentEvent;
use App\Infrastructure\Persistence\DatabaseProbe;
use App\Infrastructure\RabbitMq\MessagePublisher;
use App\Infrastructure\RabbitMq\RoutingKey;
use App\Payment\Exception\EventNotPublished;
use Doctrine\DBAL\Connection;
use Override;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * По сценарию один раз обрывает соединение издателя с базой, когда брокер уже принял событие.
 *
 * Остальные события публикует как обычно. Ошибки самой демонстрации публикации не мешают.
 */
final readonly class InterruptedEventPublisher implements EventPublisher
{
    public function __construct(
        private EventPublisher $publisher,
        private MessagePublisher $messages,
        private Connection $outboxConnection,
        private OutboxPublications $publications,
        private DatabaseProbe $demoDatabase,
        private RunJournal $journal,
        private LoggerInterface $logger,
    ) {
    }

    #[Override]
    public function publish(UnsentEvent $event): void
    {
        $publicationId = $this->startPublication($event);
        if (!$publicationId instanceof Uuid) {
            $this->publisher->publish($event);

            return;
        }

        try {
            $this->messages->publish($event->payload, $event->id, RoutingKey::from($event->type), $publicationId);
        } catch (EventNotPublished $exception) {
            $this->journal->record($publicationId, Step::PublishFailed);

            throw $exception;
        }
        $this->journal->record($publicationId, Step::Published);
        $this->interruptOnce($publicationId);
    }

    private function startPublication(UnsentEvent $event): ?Uuid
    {
        try {
            // Соединение демонстрации подолгу простаивает и могло оборваться.
            return $this->demoDatabase->reconnectIfLost() ? $this->publications->start($event) : null;
        } catch (Throwable $exception) {
            $this->logger->warning('Publication is not recorded: ' . $exception::class, ['event_id' => $event->id->toRfc4122()]);

            return null;
        }
    }

    private function interruptOnce(Uuid $publicationId): void
    {
        try {
            // Право на сбой сохраняем раньше самого сбоя, иначе издатель повторял бы его бесконечно.
            if (!$this->publications->claimFailure($publicationId)) {
                return;
            }
            /** @var int $pid */
            $pid = $this->outboxConnection->fetchOne('SELECT pg_backend_pid()');
            // Теперь отметку об отправке сохранить нельзя: PostgreSQL откатит транзакцию издателя.
            if ($this->publications->terminate($pid)) {
                $this->journal->record($publicationId, Step::MarkLost);
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Failure is not simulated: ' . $exception::class, ['publication_id' => $publicationId->toRfc4122()]);
        }
    }
}
