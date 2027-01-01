<?php

declare(strict_types=1);

namespace App\UI\Http\Request\V1\Demo;

use App\Demo\Model\Run\Scenario;
use App\UI\Http\Request\RequestData;
use OpenApi\Attributes as OA;
use Override;

#[OA\Schema(schema: 'StartRun', required: ['scenario'], type: 'object')]
final readonly class StartRunRequest implements RequestData
{
    public function __construct(
        #[OA\Property(
            description: 'normal — обычная доставка, failure_after_commit — обрыв соединения после записи оплаты, '
                . 'repeated_publication — одно событие отправлено двумя сообщениями, temporary_error — первая попытка срывается до записи, '
                . 'retries_exhausted — срываются все три попытки, contract_violation — в событии нет номера заказа, '
                . 'failure_after_publish — издатель outbox теряет базу после публикации и отправляет событие ещё раз.',
            type: 'string',
            example: Scenario::FailureAfterCommit->value,
            enum: Scenario::class,
        )]
        public Scenario $scenario,
    ) {
    }

    #[Override]
    public static function typeError(string $field): string
    {
        return 'Неизвестный сценарий.';
    }
}
