# Consistency and concurrency (target protocol)

This document describes the intended posting transaction. Database-backed repositories and posting orchestration are not implemented yet. The PostgreSQL reference schema includes tenant-scoped foreign keys, immutable posted lines and deferred per-currency balance validation.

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

The eventual implementation must document its chosen PostgreSQL isolation level and use explicit row locks for invariants that span concurrent requests. Deadlocks should be retried only for known transient SQL states with a bounded policy.

The current PHP domain model validates journal drafts in memory. It does not yet post real records or maintain account balances.
