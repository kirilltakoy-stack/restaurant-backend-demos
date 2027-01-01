<?php

declare(strict_types=1);

namespace App\Demo\Model\Run;

use DateTimeImmutable;
use LogicException;
use Symfony\Component\Uid\Uuid;

/**
 * Один запуск демонстрации. Ему соответствует одно событие кассы, отправленное один или несколько раз.
 */
final readonly class Run
{
    /** @param list<Uuid> $publicationIds идентификаторы сообщений в порядке отправки */
    public function __construct(
        public Uuid $id,
        public Uuid $eventId,
        public Scenario $scenario,
        public DateTimeImmutable $createdAt,
        public array $publicationIds,
    ) {
    }

    /**
     * Порядковый номер публикации, начиная с 1.
     */
    public function publicationNumber(Uuid $publicationId): int
    {
        foreach ($this->publicationIds as $index => $id) {
            if ($id->equals($publicationId)) {
                return $index + 1;
            }
        }

        throw new LogicException('Publication does not belong to the run.');
    }
}
