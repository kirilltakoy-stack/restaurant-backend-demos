<?php

declare(strict_types=1);

use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Assert;

it('requires positive restaurant and table IDs in PostgreSQL', function (
    int $restaurantId,
    int $tableId,
    string $constraint,
): void {
    $db = bookingConnection();
    Assert::assertSame('booking_migrator', $db->fetchOne('SELECT current_user'));

    $db->beginTransaction();
    try {
        $db->executeStatement(
            'INSERT INTO restaurant_tables (restaurant_id, table_id) VALUES (?, ?)',
            [$restaurantId, $tableId],
        );
        Assert::fail('PostgreSQL accepted an invalid table reference.');
    } catch (DriverException $error) {
        expect($error->getSQLState())->toBe('23514');
        expect($error->getMessage())->toContain($constraint);
    } finally {
        $db->rollBack();
    }
})->with([
    'zero restaurant' => [0, 1, 'restaurant_tables_restaurant_id_positive'],
    'negative restaurant' => [-1, 1, 'restaurant_tables_restaurant_id_positive'],
    'zero table' => [1, 0, 'restaurant_tables_table_id_positive'],
    'negative table' => [1, -1, 'restaurant_tables_table_id_positive'],
]);
