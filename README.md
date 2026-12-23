# LEDGERX — Financial Transaction Engine

> An auditable double-entry ledger service focused on monetary correctness, concurrency safety and deterministic accounting.

LEDGERX models money as integer minor units, records immutable journal entries and enforces the accounting invariant that every posted transaction balances to zero per currency.

## Core guarantees

- **Double-entry accounting:** total debits equal total credits for every posted journal and currency.
- **Immutable history:** posted entries are never edited; corrections are compensating entries.
- **Idempotent commands:** repeated client requests cannot create duplicate postings.
- **Atomic posting:** balances and journal lines commit in one database transaction.
- **Concurrency control:** account versions and row locks protect against lost updates and overspending.
- **Auditability:** every state transition has an actor, reason and correlation identifier.

## Architecture

```text
Client -> API -> Command Handler -> Domain Validation
                                  -> PostgreSQL Transaction
                                      ├─ Idempotency Record
                                      ├─ Journal + Lines
                                      ├─ Account Balance Projection
                                      └─ Outbox Event
```

PostgreSQL is authoritative. Events are published from a transactional outbox; consumers use an inbox/idempotency key.

## Stack

PHP 8.4+, Laravel, PostgreSQL 16+, Redis, Docker Compose, PHPUnit, PHPStan and GitHub Actions.

## Important accounting rule

Never use floating-point numbers for money. Amounts are represented as integer minor units with an explicit ISO currency code. Currency conversion is a separate, rate-versioned business operation.

## Documentation

- [Architecture and invariants](docs/architecture.md)
- [Consistency and concurrency](docs/consistency.md)
- [Security model](docs/security.md)
- [Roadmap](ROADMAP.md)
- [Contributing](CONTRIBUTING.md)

## Status

The initial repository establishes the accounting contract and implementation plan. Production readiness requires the full invariant, concurrency and recovery test suite described in the roadmap.

## License

MIT.