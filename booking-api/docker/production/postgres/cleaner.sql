-- Роль очистки есть только в публичном окружении. Права на таблицы ей выдаёт миграция.
-- Выполняется при создании базы и при каждом make production-update, поэтому рассчитан на повтор.
BEGIN;

SET LOCAL password_encryption = 'scram-sha-256';
DO $role$
BEGIN
    IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'booking_cleaner') THEN
        CREATE ROLE booking_cleaner LOGIN;
    END IF;
    EXECUTE format('ALTER ROLE booking_cleaner PASSWORD %L',
        rtrim(pg_read_file('/run/secrets/cleaner_password'), E'\r\n'));
END
$role$;

GRANT CONNECT ON DATABASE :"DBNAME" TO booking_cleaner;
GRANT USAGE ON SCHEMA public TO booking_cleaner;

COMMIT;
