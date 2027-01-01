<?php

declare(strict_types=1);

namespace App\Shared\Model;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Модель узнают по UUID. Значение задаёт её конструктор.
 */
trait UuidIdentity
{
    #[ORM\Id]
    #[ORM\Column(type: Uuid::class)]
    public readonly Uuid $id;
}
