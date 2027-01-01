<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

/**
 * Почему сообщение вернулось в очередь или было отклонено.
 */
enum FailureReason: string
{
    // Обработка сорвалась, но попытки ещё остались.
    case ProcessingError = 'processing_error';
    case AttemptsExhausted = 'attempts_exhausted';
    case ContractViolation = 'contract_violation';
    // Событие с тем же ID уже записано с другими данными.
    case EventConflict = 'event_conflict';
}
