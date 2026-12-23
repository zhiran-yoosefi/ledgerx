-- Reference PostgreSQL schema for a double-entry ledger.
-- Posting orchestration and database-backed repositories are not implemented yet.

CREATE TABLE accounts (
    id UUID PRIMARY KEY,
    tenant_id UUID NOT NULL,
    account_code TEXT NOT NULL,
    currency CHAR(3) NOT NULL CHECK (currency ~ '^[A-Z]{3}$'),
    normal_side TEXT NOT NULL CHECK (normal_side IN ('debit', 'credit')),
    status TEXT NOT NULL CHECK (status IN ('active', 'closed')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    UNIQUE (tenant_id, account_code, currency),
    UNIQUE (tenant_id, id, currency)
);

CREATE TABLE journals (
    id UUID PRIMARY KEY,
    tenant_id UUID NOT NULL,
    reference TEXT NOT NULL CHECK (length(btrim(reference)) > 0),
    status TEXT NOT NULL CHECK (status IN ('draft', 'posted', 'reversed')),
    idempotency_key TEXT NOT NULL,
    request_digest BYTEA NOT NULL CHECK (octet_length(request_digest) = 32),
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    posted_at TIMESTAMPTZ,
    UNIQUE (tenant_id, idempotency_key),
    UNIQUE (tenant_id, id),
    CHECK ((status IN ('posted', 'reversed')) = (posted_at IS NOT NULL))
);

-- Journal status is monotonic: draft -> posted -> reversed.
CREATE FUNCTION enforce_journal_status_transition()
RETURNS trigger
LANGUAGE plpgsql
AS $
BEGIN
    IF OLD.status = 'draft' AND NEW.status NOT IN ('draft', 'posted') THEN
        RAISE EXCEPTION 'Invalid journal status transition: % -> %.', OLD.status, NEW.status;
    ELSIF OLD.status = 'posted' AND NEW.status NOT IN ('posted', 'reversed') THEN
        RAISE EXCEPTION 'Invalid journal status transition: % -> %.', OLD.status, NEW.status;
    ELSIF OLD.status = 'reversed' AND NEW.status <> 'reversed' THEN
        RAISE EXCEPTION 'Reversed journals are terminal.';
    END IF;

    RETURN NEW;
END;
$;

CREATE TRIGGER journals_status_is_monotonic
BEFORE UPDATE OF status ON journals
FOR EACH ROW EXECUTE FUNCTION enforce_journal_status_transition();

CREATE TABLE journal_lines (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    tenant_id UUID NOT NULL,
    journal_id UUID NOT NULL,
    account_id UUID NOT NULL,
    currency CHAR(3) NOT NULL CHECK (currency ~ '^[A-Z]{3}$'),
    direction TEXT NOT NULL CHECK (direction IN ('debit', 'credit')),
    amount_minor BIGINT NOT NULL CHECK (amount_minor > 0),
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    FOREIGN KEY (tenant_id, journal_id)
        REFERENCES journals(tenant_id, id),
    FOREIGN KEY (tenant_id, account_id, currency)
        REFERENCES accounts(tenant_id, id, currency)
);

CREATE INDEX journal_lines_journal_idx
    ON journal_lines (tenant_id, journal_id, currency);

CREATE INDEX journals_tenant_created_idx
    ON journals (tenant_id, created_at DESC);

CREATE TABLE outbox_events (
    id UUID PRIMARY KEY,
    tenant_id UUID NOT NULL,
    aggregate_type TEXT NOT NULL,
    aggregate_id UUID NOT NULL,
    event_type TEXT NOT NULL,
    payload JSONB NOT NULL,
    occurred_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    published_at TIMESTAMPTZ,
    attempts INTEGER NOT NULL DEFAULT 0 CHECK (attempts >= 0)
);

CREATE INDEX outbox_unpublished_idx
    ON outbox_events (occurred_at, id)
    WHERE published_at IS NULL;

-- Posted journal lines are immutable. Corrections use compensating journals.
CREATE FUNCTION prevent_posted_journal_line_mutation()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    target_journal_id UUID;
    target_status TEXT;
BEGIN
    IF TG_OP <> 'INSERT' THEN
        SELECT status INTO target_status
        FROM journals
        WHERE id = OLD.journal_id;

        IF target_status IN ('posted', 'reversed') THEN
            RAISE EXCEPTION 'Posted journal lines are immutable (journal %).', OLD.journal_id;
        END IF;
    END IF;

    IF TG_OP <> 'DELETE' THEN
        SELECT status INTO target_status
        FROM journals
        WHERE id = NEW.journal_id;

        IF target_status IN ('posted', 'reversed') THEN
            RAISE EXCEPTION 'Posted journal lines are immutable (journal %).', NEW.journal_id;
        END IF;
    END IF;

    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;

    RETURN NEW;
END;
$$;

CREATE TRIGGER journal_lines_immutable_after_posting
BEFORE INSERT OR UPDATE OR DELETE ON journal_lines
FOR EACH ROW EXECUTE FUNCTION prevent_posted_journal_line_mutation();

-- Deferred validation permits all lines to be inserted before posting in one transaction.
CREATE FUNCTION assert_posted_journal_balanced()
RETURNS trigger
LANGUAGE plpgsql
AS $$
DECLARE
    target_journal_id UUID;
    target_status TEXT;
    line_count BIGINT;
BEGIN
    IF TG_TABLE_NAME = 'journals' THEN
        target_journal_id := NEW.id;
    ELSE
        target_journal_id := COALESCE(NEW.journal_id, OLD.journal_id);
    END IF;

    SELECT status INTO target_status
    FROM journals
    WHERE id = target_journal_id;

    IF target_status IN ('posted', 'reversed') THEN
        SELECT COUNT(*) INTO line_count
        FROM journal_lines
        WHERE journal_id = target_journal_id;

        IF line_count < 2 THEN
            RAISE EXCEPTION 'Posted journal % must contain at least two lines.', target_journal_id;
        END IF;

        IF EXISTS (
            SELECT currency
            FROM journal_lines
            WHERE journal_id = target_journal_id
            GROUP BY currency
            HAVING COALESCE(SUM(amount_minor) FILTER (WHERE direction = 'debit'), 0)
                <> COALESCE(SUM(amount_minor) FILTER (WHERE direction = 'credit'), 0)
        ) THEN
            RAISE EXCEPTION 'Posted journal % is not balanced per currency.', target_journal_id;
        END IF;
    END IF;

    RETURN NULL;
END;
$$;

CREATE CONSTRAINT TRIGGER journals_balance_on_post
AFTER INSERT OR UPDATE ON journals
DEFERRABLE INITIALLY DEFERRED
FOR EACH ROW EXECUTE FUNCTION assert_posted_journal_balanced();

CREATE CONSTRAINT TRIGGER journal_lines_keep_posted_journal_balanced
AFTER INSERT OR UPDATE OR DELETE ON journal_lines
DEFERRABLE INITIALLY DEFERRED
FOR EACH ROW EXECUTE FUNCTION assert_posted_journal_balanced();
