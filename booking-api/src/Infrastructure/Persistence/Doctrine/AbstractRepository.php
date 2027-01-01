<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;

/**
 * Модель задаётся один раз в modelClass(). EntityManager наследникам не виден, чтобы запрос
 * нельзя было случайно построить от чужой модели.
 *
 * @template T of object
 */
abstract readonly class AbstractRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** @return class-string<T> */
    abstract protected function modelClass(): string;

    /** @return EntityRepository<T> */
    final protected function entities(): EntityRepository
    {
        return $this->entityManager->getRepository($this->modelClass());
    }

    /** @param T $model */
    final protected function persist(object $model): void
    {
        $this->entityManager->persist($model);
    }
}
