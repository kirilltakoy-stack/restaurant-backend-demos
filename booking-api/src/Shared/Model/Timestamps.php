<?php

declare(strict_types=1);

namespace App\Shared\Model;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Когда модель создана и когда последний раз изменилась. Обе даты ставит сама модель, время ей передают.
 */
trait Timestamps
{
    #[ORM\Column(name: 'created_at', type: Types::DATETIMETZ_IMMUTABLE)]
    public readonly DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?DateTimeImmutable $updatedAt;
}
