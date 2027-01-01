BEGIN;

-- При первом запуске секреты читаются сервером, значения не попадают в текст скрипта.
SET LOCAL password_encryption = 'scram-sha-256';
DO $roles$
BEGIN
    EXECUTE format('CREATE ROLE booking_migrator LOGIN PASSWORD %L',
        rtrim(pg_read_file('/run/secrets/migrator_password'), E'\r\n'));
    EXECUTE format('CREATE ROLE booking_app LOGIN PASSWORD %L',
        rtrim(pg_read_file('/run/secrets/app_password'), E'\r\n'));
END
$roles$;

CREATE EXTENSION IF NOT EXISTS btree_gist;

REVOKE ALL ON DATABASE :"DBNAME" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"DBNAME" TO booking_migrator, booking_app;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE, CREATE ON SCHEMA public TO booking_migrator;
GRANT USAGE ON SCHEMA public TO booking_app;

COMMIT;
