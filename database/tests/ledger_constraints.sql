-- PostgreSQL integration test for posted-journal immutability and balance enforcement.
-- Run after database/schema.sql. All fixture data is rolled back.

BEGIN;

INSERT INTO accounts (id, tenant_id, account_code, currency, normal_side, status)
VALUES
    ('10000000-0000-4000-8000-000000000001', '20000000-0000-4000-8000-000000000001', 'cash', 'EUR', 'debit', 'active'),
    ('10000000-0000-4000-8000-000000000002', '20000000-0000-4000-8000-000000000001', 'revenue', 'EUR', 'credit', 'active');

INSERT INTO journals (
    id, tenant_id, reference, status, idempotency_key, request_digest
) VALUES (
    '30000000-0000-4000-8000-000000000001',
    '20000000-0000-4000-8000-000000000001',
    'ci-balanced-journal',
    'draft',
    'ci-balanced-journal',
    decode(repeat('00', 32), 'hex')
);

INSERT INTO journal_lines (
    tenant_id, journal_id, account_id, currency, direction, amount_minor
) VALUES
    ('20000000-0000-4000-8000-000000000001', '30000000-0000-4000-8000-000000000001', '10000000-0000-4000-8000-000000000001', 'EUR', 'debit', 2500),
    ('20000000-0000-4000-8000-000000000001', '30000000-0000-4000-8000-000000000001', '10000000-0000-4000-8000-000000000002', 'EUR', 'credit', 2500);

UPDATE journals
SET status = 'posted', posted_at = clock_timestamp()
WHERE id = '30000000-0000-4000-8000-000000000001';

SET CONSTRAINTS ALL IMMEDIATE;

DO $$
BEGIN
    BEGIN
        UPDATE journal_lines
        SET amount_minor = amount_minor + 1
        WHERE journal_id = '30000000-0000-4000-8000-000000000001';

        RAISE EXCEPTION 'expected_immutable_rejection';
    EXCEPTION WHEN OTHERS THEN
        IF SQLERRM = 'expected_immutable_rejection' THEN
            RAISE;
        END IF;
    END;
END;
$$;

DO $$
BEGIN
    BEGIN
        INSERT INTO journals (
            id, tenant_id, reference, status, idempotency_key, request_digest
        ) VALUES (
            '30000000-0000-4000-8000-000000000002',
            '20000000-0000-4000-8000-000000000001',
            'ci-unbalanced-journal',
            'draft',
            'ci-unbalanced-journal',
            decode(repeat('11', 32), 'hex')
        );

        INSERT INTO journal_lines (
            tenant_id, journal_id, account_id, currency, direction, amount_minor
        ) VALUES (
            '20000000-0000-4000-8000-000000000001',
            '30000000-0000-4000-8000-000000000002',
            '10000000-0000-4000-8000-000000000001',
            'EUR',
            'debit',
            100
        );

        UPDATE journals
        SET status = 'posted', posted_at = clock_timestamp()
        WHERE id = '30000000-0000-4000-8000-000000000002';

        SET CONSTRAINTS ALL IMMEDIATE;
        RAISE EXCEPTION 'expected_unbalanced_journal_rejection';
    EXCEPTION WHEN OTHERS THEN
        IF SQLERRM = 'expected_unbalanced_journal_rejection' THEN
            RAISE;
        END IF;
    END;
END;
$$;

ROLLBACK;
