# LEDGERX

**Double-entry accounting domain primitives with PostgreSQL integrity constraints.**

LEDGERX focuses on the correctness boundary of financial records: explicit currency, integer minor units, debit/credit direction, per-currency balancing, overflow-safe totals and database-enforced posting invariants.

[![CI](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml/badge.svg)](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/PostgreSQL-16-4169E1?logo=postgresql&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-blue)

## Accounting invariants

- Monetary arithmetic uses integer minor units, never binary floating point.
- Every amount carries an explicit three-letter currency code.
- Debit and credit are represented as separate directions.
- A journal contains at least two ordered, validated lines.
- Debits and credits balance independently for every currency.
- Integer overflow is rejected rather than silently corrupting totals.
- Posted journal lines cannot be changed; corrections use compensating entries.
- PostgreSQL validates the posted-journal balance at transaction commit.

## Included components

| Component | Responsibility |
|---|---|
| `Money` | Non-negative integer minor units, currency validation and overflow-safe addition |
| `JournalLine` | Account identity, positive amount and debit/credit direction |
| `JournalDraft` | Ordered line validation and per-currency balancing |
| PostgreSQL schema | Tenant-scoped accounts, journals, lines, outbox records and deferred integrity triggers |
| Database checks | Posting balance, minimum line count, status transitions and posted-line immutability |
| PHPUnit suite | Balanced/unbalanced journals, invalid inputs and arithmetic overflow |
| PostgreSQL integration test | Verifies immutable posted lines and rejects an unbalanced posting |

## Posting boundary

The PHP package validates journal drafts before persistence. The database schema independently protects critical invariants at the storage boundary. A complete posting application still needs to coordinate idempotency, account locking, balance projections and outbox publication inside a transaction.

```text
Validate command and idempotency key
              |
Begin database transaction
              |
Lock affected accounts in deterministic order
              |
Validate account status and currency
              |
Persist journal + lines
              |
Commit-time database invariant checks
              |
Update projections and publish outbox asynchronously
```

External network calls must not run while posting locks are held.

## Run locally

Requirements: PHP 8.4+, Composer and PostgreSQL 16+.

```bash
composer install
composer test
composer analyse
composer format
```

Apply the schema and run the database invariant test:

```bash
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f database/schema.sql
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f database/tests/ledger_constraints.sql
```

## Repository map

```text
src/Domain/       # Money, journal lines and draft validation
database/         # PostgreSQL schema, constraints and integration checks
tests/Unit/       # Accounting invariant and edge-case tests
docs/             # Architecture, consistency and security notes
```

## Application boundary

LEDGERX is an accounting domain library and database integrity layer. It does not provide a hosted ledger API, payment processing, bank connectivity, a production posting repository or audited financial controls. The schema and domain rules are intended to be integrated and tested within an application that supplies those operational components. It must not be used to represent customer funds without a complete review of the integration and controls.

## Engineering notes

- [Architecture and invariants](docs/architecture.md)
- [Consistency and concurrency](docs/consistency.md)
- [Security model](docs/security.md)
- [Roadmap](ROADMAP.md)
- [Contributing](CONTRIBUTING.md)

## License

MIT. See [LICENSE](LICENSE).
