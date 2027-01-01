-- Удаляет брони старше суток. Каждая порция — отдельная короткая транзакция.
-- Вместе с бронью исчезает и ключ повтора: через сутки заявка с тем же Idempotency-Key считается новой.
DO $cleanup$
DECLARE
    batch CONSTANT integer := 1000;
    deleted integer;
    total integer := 0;
BEGIN
    LOOP
        DELETE FROM reservations WHERE id IN (
            SELECT id FROM reservations WHERE created_at < now() - interval '24 hours' LIMIT batch
        );
        GET DIAGNOSTICS deleted = ROW_COUNT;
        total := total + deleted;
        COMMIT;
        EXIT WHEN deleted = 0;
        PERFORM pg_sleep(0.1);
    END LOOP;
    RAISE NOTICE 'Deleted reservations: %', total;
END
$cleanup$;
