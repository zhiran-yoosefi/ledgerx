# Consistency and concurrency

## Posting protocol

1. Begin a database transaction.
2. Insert or lock the idempotency record; reject reuse of the key with a different request fingerprint.
3. Lock affected accounts in deterministic ID order.
4. Validate account status, currency, limits and available funds.
5. Persist the immutable journal and lines.
6. Update balance projections with version checks.
7. Insert an outbox event and mark the idempotency record complete.
8. Commit.

External network calls never occur inside the posting transaction. Outbox publishers may deliver more than once, so consumers must deduplicate.

## Isolation

The implementation must document its chosen PostgreSQL isolation level and use explicit row locks for invariants that span concurrent requests. Deadlocks are retried only for known transient SQL states with a bounded policy.