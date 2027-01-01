<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Shared\Transaction\Transaction;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use Override;

/**
 * Перед commit выполняет flush(). При ошибке откатывает транзакцию и закрывает EntityManager.
 * Откат внешней транзакции через DBAL этот класс не видит: EntityManager остаётся открытым с устаревшими
 * объектами. Закрыть его и получить новый должен владелец внешней транзакции.
 */
final readonly class DoctrineTransaction implements Transaction
{
    /** @param list<DatabaseErrorTranslator> $errorTranslators */
    public function __construct(private EntityManagerInterface $entityManager, private array $errorTranslators)
    {
    }

    #[Override]
    public function run(callable $operation): mixed
    {
        try {
            return $this->entityManager->wrapInTransaction(static fn () => $operation());
        } catch (DriverException $error) {
            // Отложенные до flush нарушения ограничений переводит модуль, которому они принадлежат.
            foreach ($this->errorTranslators as $translator) {
                $translated = $translator->translate($error);
                if ($translated !== null) {
                    throw $translated;
                }
            }

            throw $error;
        }
    }
}
