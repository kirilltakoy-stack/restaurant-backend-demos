<?php

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Assert;

it('runs with application privileges only', function (): void {
    $db = bookingConnection();
    expect($db->fetchOne('SELECT current_user'))->toBe('booking_app');
    expect($db->fetchOne(<<<'SQL'
        SELECT rolsuper OR rolcreatedb OR rolcreaterole OR rolreplication OR rolbypassrls
            OR pg_has_role('booking_migrator', 'MEMBER')
            OR has_database_privilege(current_database(), 'CREATE, TEMP')
            OR has_schema_privilege('public', 'CREATE')
            OR has_table_privilege('reservations', 'TRUNCATE, TRIGGER, REFERENCES')
        FROM pg_roles WHERE rolname = current_user
        SQL))->toBeFalse();
});

it('refuses operations outside the application contract', function (string $sql): void {
    $db = bookingConnection();
    // Проверяем реальные отказы. Даже при лишних правах тест не оставляет изменений.
    $db->beginTransaction();
    try {
        $db->executeStatement($sql);
        Assert::fail('PostgreSQL allowed a restricted operation.');
    } catch (DriverException $error) {
        expect($error->getSQLState())->toBe('42501');
    } finally {
        $db->rollBack();
    }
})->with([
    'read migrations' => 'SELECT * FROM doctrine_migration_versions LIMIT 0',
    'create table' => 'CREATE TABLE booking_permission_probe (id integer)',
    'create role' => 'CREATE ROLE booking_permission_probe',
]);

it('uses the configured CLI connection timeout and application name', function (): void {
    $db = bookingConnection();
    $options = $db->getParams()['driverOptions'] ?? [];
    expect($options[PDO::ATTR_TIMEOUT] ?? null)->toBe((int) getenv('PGCONNECT_TIMEOUT'));
    expect($db->fetchOne('SHOW application_name'))->toBe(getenv('PGAPPNAME'));
});

it('rejects invalid connection settings before connecting', function (string $name, ?string $value): void {
    $previous = getenv($name);
    try {
        putenv($value === null ? $name : $name . '=' . $value);
        expect(static fn (): Connection => bookingConnection())->toThrow(RuntimeException::class, $name);
    } finally {
        putenv($previous === false ? $name : $name . '=' . $previous);
    }
})->with([
    ['PGHOST', null],
    ['PGDATABASE', ''],
    ['PGUSER', '  '],
    ['PGPASSWORD_FILE', ''],
    ['PGCONNECT_TIMEOUT', null],
    ['PGCONNECT_TIMEOUT', '1'],
    ['PGCONNECT_TIMEOUT', '2.5'],
    ['PGCONNECT_TIMEOUT', '5s'],
]);
