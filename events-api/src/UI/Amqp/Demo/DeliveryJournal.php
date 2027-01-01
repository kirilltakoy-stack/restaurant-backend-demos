<?php

declare(strict_types=1);

namespace App\UI\Amqp\Demo;

use App\Demo\Journal\RunJournal;
use App\Demo\Model\Run\FailureReason;
use App\Demo\Model\Run\Step;
use App\UI\Amqp\MessageCounter;
use PhpAmqpLib\Message\AMQPMessage;
use Symfony\Component\Uid\Uuid;

/**
 * Записывает шаг обработки вместе с публикацией и номером доставки из сообщения.
 */
final readonly class DeliveryJournal
{
    public function __construct(private RunJournal $journal)
    {
    }

    public function record(Step $step, AMQPMessage $message, ?FailureReason $reason = null): void
    {
        $publicationId = PublicationId::read($message);
        if (!$publicationId instanceof Uuid) {
            return;
        }

        // Брокер считает прежние выдачи сообщения. При первой доставке заголовка нет.
        $delivery = MessageCounter::Acquired->read($message) + 1;
        $this->journal->record($publicationId, $step, $delivery, $message->isRedelivered() === true, $reason);
    }
}
