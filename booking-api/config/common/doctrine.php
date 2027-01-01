<?php

declare(strict_types=1);

use App\Infrastructure\Persistence\Doctrine\ExclusionAwareSchemaManagerFactory;
use App\Infrastructure\Persistence\Doctrine\Type\UuidType;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Uid\Uuid;

$requiredEnv = static function (string $name): string {
    $value = getenv($name);
    if ($value === false || trim($value) === '') {
        throw new RuntimeException(sprintf('Missing environment variable %s.', $name));
    }

    return $value;
};

return [
    Connection::class => static function () use ($requiredEnv): Connection {
        $timeout = filter_var(
            $requiredEnv('PGCONNECT_TIMEOUT'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 2]],
        );
        if ($timeout === false) {
            throw new RuntimeException('PGCONNECT_TIMEOUT must be an integer of at least 2 seconds.');
        }

        $file = $requiredEnv('PGPASSWORD_FILE');
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('PostgreSQL password file is unavailable.');
        }
        $password = rtrim((string) file_get_contents($file), "\r\n");
        if ($password === '') {
            throw new RuntimeException('PostgreSQL password file is empty.');
        }

        // Регистрируем UUID только для этого соединения, сохраняя встроенные типы DBAL.
        $config = new Configuration();
        $config->setTypeProvider(new TypeRegistry([Uuid::class => UuidType::class]));
        $config->setSchemaManagerFactory(new ExclusionAwareSchemaManagerFactory());

        return DriverManager::getConnection([
            'driver' => 'pdo_pgsql',
            'host' => $requiredEnv('PGHOST'),
            'dbname' => $requiredEnv('PGDATABASE'),
            'user' => $requiredEnv('PGUSER'),
            'password' => $password,
            // PDO задаёт connect_timeout самостоятельно, перекрывая значение из окружения libpq.
            'driverOptions' => [PDO::ATTR_TIMEOUT => $timeout],
        ], $config);
    },
    EntityManagerInterface::class => static function (Connection $connection) use ($requiredEnv): EntityManager {
        // В production разметка сущностей разбирается один раз. У каждого релиза должен быть свой каталог кеша.
        $cache = match ($requiredEnv('APP_ENV')) {
            'development' => new ArrayAdapter(),
            'production' => new FilesystemAdapter('doctrine', directory: $requiredEnv('APP_CACHE_DIR')),
            default => throw new RuntimeException('APP_ENV must be development or production.'),
        };
        $config = ORMSetup::createAttributeMetadataConfig(
            paths: glob(dirname(__DIR__, 2) . '/src/*/Model', GLOB_ONLYDIR) ?: [],
            cache: $cache,
        );
        $config->enableNativeLazyObjects(true);

        return new EntityManager($connection, $config);
    },
];
