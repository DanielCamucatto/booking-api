# 2. Idempotency keys are claimed inside the booking transaction

Date: 2026-12-02. Status: accepted.

## Context

A mobile client times out on `POST /bookings` and retries. Without care it books twice, or the second attempt fails with `409` against the client's own first booking.

## Options

1. A generic middleware that caches responses by key (in Redis, for example). Between "the booking committed" and "the response was cached" a crash loses the link; two concurrent retries both run.
2. **Claim the key in the same database transaction as the booking.** `INSERT … ON CONFLICT DO NOTHING` on `(user_id, key)`, then create the booking and attach its id to the key.

## Decision

Option 2.

- A concurrent retry blocks on the key's primary key until the first transaction ends, then reads the key and returns the same booking with `Idempotent-Replayed: true`.
- If the first attempt fails (overlap, validation), its transaction rolls back and takes the key with it, so a retry is evaluated afresh.
- The key stores a SHA-256 of what defines the booking (resource and instants); the same key with a different request is `422`.

## Consequences

- 20 concurrent requests with one key produce 20 × `201` and one booking (`tests/concurrency.sh`).
- A replay returns the booking as it is now (for example, already confirmed), not a byte-for-byte copy of the first response.
- Keys are kept indefinitely; expiring them after a day would be a scheduled delete, not needed at this size.
