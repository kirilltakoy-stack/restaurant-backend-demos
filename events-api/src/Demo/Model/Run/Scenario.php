<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

enum Scenario: string
{
    case Normal = 'normal';
    case FailureAfterCommit = 'failure_after_commit';
    // Касса отправляет одно событие дважды, двумя отдельными сообщениями.
    case RepeatedPublication = 'repeated_publication';
    // Первая попытка срывается до записи оплаты, вторая проходит.
    case TemporaryError = 'temporary_error';
    // Срывается каждая попытка.
    case RetriesExhausted = 'retries_exhausted';
    // Неисправный отправитель публикует событие без номера заказа.
    case ContractViolation = 'contract_violation';
    // Издатель outbox теряет базу между подтверждением брокера и отметкой об отправке.
    case FailureAfterPublish = 'failure_after_publish';

    public function publications(): int
    {
        return $this === self::RepeatedPublication ? 2 : 1;
    }

    /**
     * Нужно ли проследить оплату до начисления баллов. Остальные сценарии заканчиваются записью оплаты.
     */
    public function tracksLoyalty(): bool
    {
        return $this === self::FailureAfterPublish;
    }
}
