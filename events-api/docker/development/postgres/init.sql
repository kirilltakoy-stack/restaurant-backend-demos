BEGIN;

-- При первом запуске секреты читаются сервером, значения не попадают в текст скрипта.
SET LOCAL password_encryption = 'scram-sha-256';
DO $roles$
BEGIN
    EXECUTE format('CREATE ROLE events_migrator LOGIN PASSWORD %L',
        rtrim(pg_read_file('/run/secrets/events_migrator_password'), E'\r\n'));
    EXECUTE format('CREATE ROLE events_app LOGIN PASSWORD %L',
        rtrim(pg_read_file('/run/secrets/events_app_password'), E'\r\n'));
END
$roles$;


REVOKE ALL ON DATABASE :"DBNAME" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"DBNAME" TO events_migrator, events_app;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE, CREATE ON SCHEMA public TO events_migrator;
GRANT USAGE ON SCHEMA public TO events_app;

-- Только для тестов: копии таблиц, которые не видят работающие процессы.
CREATE SCHEMA tests AUTHORIZATION events_app;

COMMIT;
