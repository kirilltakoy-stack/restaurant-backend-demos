<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

enum Status: string
{
    case Processing = 'processing';
    case Completed = 'completed';
    // Обработка закончена, но хотя бы одно сообщение попало в DLQ.
    case DeadLettered = 'dead_lettered';
    case PublishFailed = 'publish_failed';
    // За отведённое время обработка не завершилась. Она может закончиться позже.
    case TimedOut = 'timed_out';
}
