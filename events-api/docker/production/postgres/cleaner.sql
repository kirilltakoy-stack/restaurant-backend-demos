-- Роль очистки есть только в публичном окружении. Права на таблицы ей выдаёт миграция.
-- Выполняется при создании базы и при каждом make production-update, поэтому рассчитан на повтор.
BEGIN;

SET LOCAL password_encryption = 'scram-sha-256';
DO $role$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'events_cleaner') THEN
        CREATE ROLE events_cleaner LOGIN;
    END IF;
    EXECUTE format('ALTER ROLE events_cleaner PASSWORD %L',
        rtrim(pg_read_file('/run/secrets/events_cleaner_password'), E'\r\n'));
END
$role$;

GRANT CONNECT ON DATABASE :"DBNAME" TO events_cleaner;
GRANT USAGE ON SCHEMA public TO events_cleaner;

COMMIT;
