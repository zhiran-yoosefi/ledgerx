# Roadmap

## Delivered

- [x] Integer-minor-unit money values and overflow-safe arithmetic.
- [x] Journal validation with per-currency debit/credit balancing.
- [x] Tenant-scoped PostgreSQL schema and deferred balance constraints.
- [x] Transactional posting service with deterministic account-row locking.
- [x] Account ownership, active status and currency validation inside the posting transaction.
- [x] Idempotency-key enforcement using a request digest.
- [x] Atomic journal, journal-line and outbox-event persistence.
- [x] PostgreSQL integration tests for posting, idempotent replay and conflicting requests.

## Next milestones

- [ ] Add an outbox dispatcher with lease ownership, retries and idempotent consumers.
- [ ] Add account balance projections and a read/query API.
- [ ] Add reversal orchestration using compensating journals.
- [ ] Add period close, reconciliation and invariant audit commands.
- [ ] Add concurrency, deadlock and crash-recovery tests.
- [ ] Publish reproducible throughput and contention benchmarks.
- [ ] Complete a controls review before use with real customer funds.

LEDGERX posts balanced journals and records an outbox event. It does not yet provide a balance projection, dispatcher, reconciliation service or regulated custody controls.
