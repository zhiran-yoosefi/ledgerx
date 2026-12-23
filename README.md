# LEDGERX

**Double-entry accounting domain primitives with exact integer arithmetic.**

LEDGERX focuses on the correctness boundary of financial records: explicit currency, integer minor units, debit/credit direction, per-currency balancing and overflow-safe totals.

[![CI](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml/badge.svg)](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-blue)

> **Project status:** an actively developed accounting domain prototype. It is not a ledger service, payment processor or production accounting system.

## Non-negotiable invariants

- No binary floating-point values in monetary arithmetic.
- Amounts use integer minor units and an explicit three-letter currency code.
- Debit and credit are represented as separate directions.
- A journal draft contains at least two ordered, validated lines.
- Debits and credits balance independently for every currency.
- Integer overflow is rejected rather than silently corrupting totals.
- Posted records are intended to be immutable; corrections should be compensating entries.

## Implemented

| Component | Responsibility |
|---|---|
| `Money` | Non-negative integer minor units, currency validation and overflow-safe addition |
| `JournalLine` | Account identity, positive amount and debit/credit direction |
| `JournalDraft` | Ordered line validation and per-currency balancing |
| PHPUnit suite | Balanced/unbalanced journals, invalid inputs and arithmetic overflow |

## Posting transaction target

```text
Validate command and idempotency key
              |
Begin database transaction
              |
Lock affected accounts in deterministic order
              |
Validate account status and currency
              |
Persist immutable journal + lines
              |
Update balance projection + outbox
              |
Commit
```

The accounting invariant must be enforced inside the persistence transaction as well as in the domain layer. Network calls must not occur while holding posting locks.

## Run locally

Requirements: PHP 8.4+ and Composer.

```bash
composer install
composer test
composer analyse
composer format
```

## Repository map

```text
src/Domain/       # Money, journal lines and draft validation
database/         # Reference PostgreSQL schema and deferred integrity triggers
tests/Unit/       # Accounting invariant and edge-case tests
docs/             # Architecture, consistency and security notes
```

## Not implemented yet

Persistent accounts, immutable posted journals, database transaction orchestration, idempotency storage, balance projections, concurrency control, transactional outbox, reconciliation and audit reporting are roadmap items. This repository does not handle real funds or customer balances.

## Financial safety

The project has not been audited and is not connected to a bank or payment network. Do not use it to record customer funds or balances.

## Engineering notes

- [Architecture and invariants](docs/architecture.md)
- [Consistency and concurrency](docs/consistency.md)
- [Security model](docs/security.md)
- [Roadmap](ROADMAP.md)
- [Contributing](CONTRIBUTING.md)

## License

MIT.
