<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;
use Doctrine\DBAL\Types\GuidType;
use Override;
use Symfony\Component\Uid\Exception\InvalidArgumentException as InvalidUuid;
use Symfony\Component\Uid\Uuid;

final class UuidType extends GuidType
{
    /**
     * @throws InvalidType
     */
    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        if ($value !== null && !$value instanceof Uuid) {
            throw InvalidType::new($value, Uuid::class, [Uuid::class, 'null']);
        }

        return $value?->toRfc4122();
    }

    /**
     * @throws InvalidType
     * @throws InvalidFormat
     */
    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?Uuid
    {
        if ($value === null || $value instanceof Uuid) {
            return $value;
        }
        if (!is_string($value)) {
            throw InvalidType::new($value, Uuid::class, ['string', Uuid::class, 'null']);
        }

        try {
            return Uuid::fromString($value);
        } catch (InvalidUuid $exception) {
            throw InvalidFormat::new($value, Uuid::class, 'UUID', $exception);
        }
    }
}
