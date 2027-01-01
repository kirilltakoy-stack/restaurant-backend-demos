-- Удаляет данные демонстрации. Каждая порция — отдельная короткая транзакция.
--
-- Строки payments и loyalty_accruals отсекают повторную доставку, поэтому удалять их можно, только когда
-- сообщений этого запуска в очередях уже нет. Завершённый запуск удаляется через сутки. Если завершение
-- не подтверждено (нет ACK, публикация не подтверждена, журнал потерял шаг), данные хранятся 7 дней.
-- Запуск с неотправленным событием в outbox не удаляется: сначала событие должно уйти.
DO $cleanup$
DECLARE
    batch CONSTANT integer := 500;
    deleted integer;
    runs integer := 0;
    orphans integer := 0;
    unsent integer;
BEGIN
    LOOP
        WITH expired AS MATERIALIZED (
            SELECT r.id, r.event_id
            FROM demo_runs r
            WHERE r.created_at < now() - interval '24 hours'
                AND NOT EXISTS (
                    SELECT FROM outbox o WHERE o.payload->>'paymentId' = r.event_id::text AND o.sent_at IS NULL
                )
                AND (
                    r.created_at < now() - interval '7 days'
                    OR (
                        -- Каждая публикация подтверждена обработчиком или прочитана из DLQ.
                        NOT EXISTS (
                            SELECT FROM demo_publications p
                            WHERE p.run_id = r.id AND NOT EXISTS (
                                SELECT FROM demo_steps s WHERE s.publication_id = p.id AND s.step IN ('ack_sent', 'dead_lettered')
                            )
                        )
                        -- Если гость известен, баллы уже начислены.
                        AND NOT EXISTS (
                            SELECT FROM payments p
                            WHERE p.event_id = r.event_id AND p.guest_id IS NOT NULL
                                AND NOT EXISTS (SELECT FROM loyalty_accruals a WHERE a.payment_id = p.event_id)
                        )
                    )
                )
            LIMIT batch
        ), accruals AS (
            DELETE FROM loyalty_accruals a USING expired e WHERE a.payment_id = e.event_id
        ), events AS (
            DELETE FROM outbox o USING expired e WHERE o.payload->>'paymentId' = e.event_id::text
        ), paid AS (
            DELETE FROM payments p USING expired e WHERE p.event_id = e.event_id
        )
        -- Публикации, шаги и отметки о сбоях удаляет каскад.
        DELETE FROM demo_runs r USING expired e WHERE r.id = e.id;
        GET DIAGNOSTICS deleted = ROW_COUNT;
        runs := runs + deleted;
        COMMIT;
        EXIT WHEN deleted = 0;
        PERFORM pg_sleep(0.1);
    END LOOP;

    -- Опоздавшее сообщение могло записать оплату уже после удаления запуска.
    LOOP
        WITH expired AS MATERIALIZED (
            SELECT p.event_id
            FROM payments p
            WHERE p.created_at < now() - interval '7 days'
                AND NOT EXISTS (SELECT FROM demo_runs r WHERE r.event_id = p.event_id)
                AND NOT EXISTS (
                    SELECT FROM outbox o WHERE o.payload->>'paymentId' = p.event_id::text AND o.sent_at IS NULL
                )
            LIMIT batch
        ), accruals AS (
            DELETE FROM loyalty_accruals a USING expired e WHERE a.payment_id = e.event_id
        ), events AS (
            DELETE FROM outbox o USING expired e WHERE o.payload->>'paymentId' = e.event_id::text
        )
        DELETE FROM payments p USING expired e WHERE p.event_id = e.event_id;
        GET DIAGNOSTICS deleted = ROW_COUNT;
        orphans := orphans + deleted;
        COMMIT;
        EXIT WHEN deleted = 0;
        PERFORM pg_sleep(0.1);
    END LOOP;

    -- Так же могло опоздать и начисление.
    LOOP
        DELETE FROM loyalty_accruals WHERE payment_id IN (
            SELECT a.payment_id FROM loyalty_accruals a
            WHERE a.created_at < now() - interval '7 days'
                AND NOT EXISTS (SELECT FROM payments p WHERE p.event_id = a.payment_id)
            LIMIT batch
        );
        GET DIAGNOSTICS deleted = ROW_COUNT;
        orphans := orphans + deleted;
        COMMIT;
        EXIT WHEN deleted = 0;
        PERFORM pg_sleep(0.1);
    END LOOP;

    SELECT count(*) INTO unsent FROM outbox WHERE sent_at IS NULL AND created_at < now() - interval '1 hour';
    RAISE NOTICE 'Deleted runs: %, records without a run: %. Unsent events older than an hour: %', runs, orphans, unsent;
END
$cleanup$;
