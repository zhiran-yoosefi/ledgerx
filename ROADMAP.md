# Roadmap

## Completed domain foundation

- [x] Define double-entry and immutable-posting invariants.
- [x] Implement integer-minor-unit Money values and same-currency arithmetic.
- [x] Reject integer overflow in monetary addition and journal totals.
- [x] Implement validated journal lines and per-currency draft balancing.
- [x] Add a PostgreSQL reference schema with tenant-scoped keys and deferred balance validation.
- [x] Add unit tests for balanced/unbalanced journals and arithmetic edge cases.

## Next milestones

- [ ] Implement database-backed account and journal repositories.
- [ ] Implement balanced journal posting in a single transaction.
- [ ] Add idempotency-key storage and request fingerprint validation.
- [ ] Add account-level locking and optimistic version checks.
- [ ] Add transactional outbox and consumer inbox.
- [ ] Add reversal workflows using compensating entries.
- [ ] Add reconciliation reports and invariant audit commands.
- [ ] Add property-based, concurrency and crash-recovery tests.
- [ ] Publish reproducible throughput and contention benchmarks.

The SQL schema is a reference design until it is exercised by integration tests against PostgreSQL. No real financial records are processed.
