# LEDGERX

**A transactional double-entry ledger posting engine for PHP and PostgreSQL.**

LEDGERX combines exact integer monetary arithmetic, per-currency journal validation, tenant-scoped account locking, idempotent posting and a transactional outbox. PostgreSQL independently enforces the posted-journal invariants at commit time.

[![CI](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml/badge.svg)](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16-4169E1?logo=postgresql&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-blue)

## Accounting invariants

- Monetary arithmetic uses integer minor units, never binary floating point.
- Every amount carries an explicit currency code.
- Debits and credits balance independently for every currency.
- Account ownership, active status and currency are checked inside the posting transaction.
- Account rows are locked in deterministic order to reduce deadlock risk.
- An idempotency key cannot be reused for a different journal request.
- Journal lines become immutable after posting.
- PostgreSQL performs deferred balance checks before transaction commit.
- A `journal.posted` outbox event is committed atomically with the journal.

## Posting a journal

Apply the schema, then construct a balanced draft and pass it to `PostingService`:

```php
use LedgerX\Application\PostingService;
use LedgerX\Domain\Direction;
use LedgerX\Domain\JournalDraft;
use LedgerX\Domain\JournalLine;
use LedgerX\Domain\Money;

$service = new PostingService($pdo);

$draft = new JournalDraft('invoice-2026-0042', [
    new JournalLine($cashAccountUuid, new Money(12500, 'EUR'), Direction::Debit),
    new JournalLine($revenueAccountUuid, new Money(12500, 'EUR'), Direction::Credit),
]);

$result = $service->post(
    tenantId: $tenantUuid,
    idempotencyKey: 'invoice:2026-0042:post',
    draft: $draft,
);
```

The service validates the draft, opens its own transaction, locks and validates all referenced accounts, inserts the journal and lines, transitions the journal to `posted`, appends the outbox event and commits. Repeating the same request returns the original journal ID; reusing the key with different content raises a domain error.

## Transaction boundary

```text
Validate draft and request digest
              |
Begin transaction
              |
Check idempotency key
              |
Lock tenant accounts in sorted order
              |
Validate account status and currency
              |
Insert draft + journal lines
              |
Transition to posted
              |
Insert transactional outbox event
              |
Deferred PostgreSQL balance checks
              |
Commit
```

Do not perform network calls while account locks are held. An outbox publisher should claim unpublished events separately and make delivery idempotent.

## Local development

Requirements: PHP 8.4+, Composer, PDO PostgreSQL driver and PostgreSQL 16+.

```bash
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f database/schema.sql
composer install
composer test
composer analyse
composer format
```

Set `LEDGERX_TEST_DSN`, `LEDGERX_TEST_USER` and `LEDGERX_TEST_PASSWORD` to enable the PostgreSQL integration suite.

## Repository map

```text
src/Domain/       # Money, journal lines and balanced draft validation
src/Application/  # Transactional posting service and result
database/         # Tenant-scoped schema, deferred constraints and SQL tests
tests/            # Unit and PostgreSQL integration tests
docs/             # Architecture, consistency and security model
```

## Operational boundary

LEDGERX implements transactional journal posting and an outbox write. It does not yet include account balance projections, a balance-query API, an outbox dispatcher, reversal orchestration, reconciliation, external payment rails or audited financial controls. It is not a regulated banking or custody system and must not be used to represent customer funds without a complete application and controls review.

## Engineering notes

- [Architecture and invariants](docs/architecture.md)
- [Consistency and concurrency](docs/consistency.md)
- [Security model](docs/security.md)
- [Roadmap](ROADMAP.md)
- [Contributing](CONTRIBUTING.md)

## License

MIT. See [LICENSE](LICENSE).
