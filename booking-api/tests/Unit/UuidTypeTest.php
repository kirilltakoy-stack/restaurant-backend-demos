<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Doctrine\Type\UuidType;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Exception\InvalidFormat;
use Doctrine\DBAL\Types\Exception\InvalidType;
use PHPUnit\Framework\Assert;
use Symfony\Component\Uid\Exception\InvalidArgumentException as InvalidUuid;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV4;
use Symfony\Component\Uid\UuidV7;

it('preserves the UUID version and writes canonical text', function (string $value, string $expectedClass): void {
    $type = new UuidType();
    $platform = new PostgreSQLPlatform();
    $uuid = $type->convertToPHPValue(strtoupper($value), $platform);

    Assert::assertInstanceOf(Uuid::class, $uuid);
    expect($uuid::class)->toBe($expectedClass);
    expect($type->convertToDatabaseValue($uuid, $platform))->toBe($value);
    expect($type->convertToPHPValue($uuid, $platform))->toBe($uuid);
})->with([
    'v4' => ['ba31bba8-eb1b-4174-8e74-f52bfbf87dd9', UuidV4::class],
    'v7' => ['01941234-abcd-7ef0-9abc-123456789abc', UuidV7::class],
]);

it('preserves null in both directions', function (): void {
    $type = new UuidType();
    $platform = new PostgreSQLPlatform();

    expect($type->convertToPHPValue(null, $platform))->toBeNull();
    expect($type->convertToDatabaseValue(null, $platform))->toBeNull();
});

it('rejects a raw UUID string on write', function (): void {
    (new UuidType())->convertToDatabaseValue(Uuid::v4()->toRfc4122(), new PostgreSQLPlatform());
})->throws(InvalidType::class);

it('rejects unsupported types in both directions', function (mixed $value): void {
    $type = new UuidType();
    $platform = new PostgreSQLPlatform();

    expect(static fn (): ?Uuid => $type->convertToPHPValue($value, $platform))->toThrow(InvalidType::class);
    expect(static fn (): ?string => $type->convertToDatabaseValue($value, $platform))->toThrow(InvalidType::class);
})->with([
    'integer' => [42],
    'array' => [[]],
    'object' => [new stdClass()],
]);

it('reports malformed UUID text as a DBAL format error and keeps the cause', function (): void {
    try {
        (new UuidType())->convertToPHPValue('invalid-uuid', new PostgreSQLPlatform());
        Assert::fail('Expected a UUID conversion error.');
    } catch (InvalidFormat $error) {
        Assert::assertInstanceOf(InvalidUuid::class, $error->getPrevious());
    }
});
