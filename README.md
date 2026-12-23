# LEDGERX

**An auditable double-entry accounting domain model in PHP.**

LEDGERX focuses on monetary representation and journal validation. The repository currently contains framework-independent value objects and a small unit-test suite. It is **not yet a ledger service, payment processor or production accounting system**.

[![CI](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml/badge.svg)](https://github.com/zhiran-yoosefi/ledgerx/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-blue)

## Accounting invariants

- Represent amounts as integer minor units, never binary floating-point values.
- Keep currency explicit and reject malformed currency codes.
- Represent debit and credit as separate directions.
- Require journal drafts to contain at least two valid lines.
- Balance debits and credits independently for each currency.

## Implemented today

| Component | Current implementation |
|---|---|
| `Money` | Non-negative integer minor units, ISO-style currency validation, same-currency addition and equality |
| `JournalLine` | Account, amount and debit/credit direction validation |
| `JournalDraft` | Minimum line count, line type validation and per-currency balancing check |
| Unit tests | Balanced and unbalanced journal draft cases |

## Planned, not yet implemented

Persistent accounts, immutable posted journals, database transactions, idempotency keys, account balance projections, concurrency control, transactional outbox, reconciliation and audit reporting are future milestones. No real funds or customer balances are handled by this repository.

## Posting model direction

```text
Command
  |
Validate draft
  |
Check idempotency key
  |
Database transaction
  +-- immutable journal
  +-- account balance projection
  +-- outbox event
  |
Commit
```

A production implementation must enforce the accounting invariant inside the persistence transaction as well as in the domain layer.

## Run the tests

Requirements: PHP 8.4+ and Composer.

```bash
composer install
composer test
```

## Repository structure

```text
src/Domain/       # Money, journal lines and draft validation
tests/Unit/       # PHPUnit tests
docs/             # Accounting, consistency and security notes
```

## Financial safety status

This project is an educational engineering prototype. It is not audited, is not connected to a bank or payment network, and must not be used to record real customer funds or balances.

## Roadmap

See [ROADMAP.md](ROADMAP.md), [architecture and invariants](docs/architecture.md), [consistency notes](docs/consistency.md) and [security model](docs/security.md).

## License

MIT.
