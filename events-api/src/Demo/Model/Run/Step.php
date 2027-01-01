<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

/**
 * Этап обработки события. Порядок вариантов совпадает с порядком этапов внутри одной доставки.
 * Попадание в DLQ завершает всю публикацию.
 */
enum Step: string
{
    case Published = 'published';
    case PublishFailed = 'publish_failed';
    // Сообщение уже у брокера, но издатель не смог сохранить отметку об отправке.
    case MarkLost = 'mark_lost';
    case Delivered = 'delivered';
    case Committed = 'committed';
    case Accrued = 'accrued';
    case Duplicate = 'duplicate';
    // Обработка сорвалась, сообщение вернулось в очередь и придёт снова после паузы.
    case RetryScheduled = 'retry_scheduled';
    // Обработчик отказался от сообщения. Дошло ли оно до DLQ, показывает DeadLettered.
    case Rejected = 'rejected';
    case ConnectionClosed = 'connection_closed';
    case AckSent = 'ack_sent';
    case DeadLettered = 'dead_lettered';

    public function position(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
