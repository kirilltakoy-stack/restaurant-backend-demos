<?php

declare(strict_types=1);

use App\Infrastructure\RabbitMq\ConnectionFactory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

$requiredEnv = static function (string $name): string {
    $value = getenv($name);
    if ($value === false || trim($value) === '') {
        throw new RuntimeException(sprintf('Missing environment variable %s.', $name));
    }

    return $value;
};

$secret = static function (string $name) use ($requiredEnv): string {
    $file = $requiredEnv($name);
    $value = is_file($file) && is_readable($file) ? rtrim((string) file_get_contents($file), "\r\n") : '';
    if ($value === '') {
        throw new RuntimeException(sprintf('Secret file from %s is unavailable or empty.', $name));
    }

    return $value;
};

$connect = static fn (): Connection => DriverManager::getConnection([
    'driver' => 'pdo_pgsql',
    'host' => $requiredEnv('PGHOST'),
    'dbname' => $requiredEnv('PGDATABASE'),
    'user' => $requiredEnv('PGUSER'),
    'password' => $secret('PGPASSWORD_FILE'),
    // PDO задаёт connect_timeout самостоятельно, перекрывая значение из окружения libpq.
    'driverOptions' => [PDO::ATTR_TIMEOUT => (int) $requiredEnv('PGCONNECT_TIMEOUT')],
]);

return [
    Connection::class => $connect,
    // Записи демонстрации, которые должны пережить откат основной транзакции.
    'demo.connection' => $connect,
    ConnectionFactory::class => static fn (): ConnectionFactory => new ConnectionFactory(
        host: $requiredEnv('RABBITMQ_HOST'),
        user: $requiredEnv('RABBITMQ_USER'),
        password: $secret('RABBITMQ_PASSWORD_FILE'),
    ),
];
