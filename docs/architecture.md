# Architecture and invariants

## Domain model

An Account belongs to a ledger and has a currency. A Journal is a business event. JournalLines are immutable debit or credit facts. A Posting is the atomic operation that validates and persists a balanced journal.

## Invariants

1. A posted journal has at least two lines.
2. Sum(debits) equals sum(credits) for each currency in the journal.
3. Amounts are positive integer minor units; direction is represented separately.
4. Posted lines are immutable. Corrections use reversal journals linked to the original.
5. A journal, its balance projection, idempotency record and outbox event commit atomically.

## Layering

Domain value objects and policies are framework-independent. Application commands orchestrate use-cases. Infrastructure contains Eloquent repositories, transaction management and message publishing. HTTP controllers validate transport shape only.