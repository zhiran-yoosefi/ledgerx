# Contributing

## Development setup

Requirements: PHP 8.4+ and Composer.

```bash
composer install
composer test
composer analyse
composer format
```

Docker builds a test-runner image. Database-backed posting is not integrated yet.

## Accounting expectations

- Every monetary amount must use integer minor units.
- Currency mismatches must fail explicitly.
- Journal validation must balance each currency independently.
- Arithmetic overflow must never wrap or silently truncate.
- Posted history must be immutable; corrections use compensating entries.
- Posting must eventually be tested under concurrent transactions and duplicate requests.

Never commit real account data, credentials or customer financial records. The reference schema is not a production ledger until the transaction boundary and PostgreSQL integration tests are implemented.
