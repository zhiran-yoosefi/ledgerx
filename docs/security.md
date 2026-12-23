# Security model

- Authenticate service clients with scoped credentials and rotate secrets.
- Authorize every account and ledger operation at the application boundary.
- Enforce tenant scoping in repository queries, not only in controllers.
- Never log full payment credentials, access tokens or sensitive customer payloads.
- Use append-only audit events for privileged actions.
- Apply request size limits, rate limits and strict input validation.
- Store secrets outside source control and use separate credentials per environment.
- Require idempotency keys for money-moving commands.