<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

use Symfony\Component\Uid\Uuid;

/**
 * Что произошло с оплатой после записи: публикации события из outbox и начисленные баллы.
 */
final readonly class LoyaltyResult
{
    /**
     * @param int $events сколько событий об этой оплате создано в outbox
     * @param list<Uuid> $publicationIds попытки публикации по порядку
     */
    public function __construct(
        public int $events,
        public array $publicationIds,
        public int $accruals,
        public int $points,
    ) {
    }
}
