# 1. PostgreSQL enforces "no overlapping bookings"

Date: 2026-12-02. Status: accepted.

## Context

Two requests for the same slot can arrive at the same moment, on different application instances. The rule "two active bookings of a resource never overlap" must hold anyway.

## Options

| Option | Problem |
| --- | --- |
| Check for overlaps, then insert | Both requests pass the check before either inserts. Tests on one connection never see it. |
| Lock the resource row (`SELECT … FOR UPDATE`), then check and insert | Correct only where every code path remembers to lock; serializes all bookings of a resource; nothing stops a script or another service from writing directly. |
| Serializable isolation | Correct, but retries on serialization failures must be written everywhere, and the failure does not say which booking conflicts. |
| **Exclusion constraint** `EXCLUDE USING gist (resource_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status IN ('held', 'confirmed'))` | Needs PostgreSQL and the `btree_gist` extension. |

## Decision

The exclusion constraint. The application maps SQLSTATE `23P01` to `409 Conflict` and reports the conflicting interval. Validation of opening hours and durations stays in PHP, where the messages are better; the overlap rule lives only in the database.

## Consequences

- Proven with 50 concurrent HTTP requests against the production image: one `201`, 49 `409` (`tests/concurrency.sh`, run in CI). A test also inserts overlapping rows with raw SQL and expects the violation.
- Half-open ranges make back-to-back bookings valid; the partial `WHERE` makes cancelled and expired bookings free their slot.
- The GiST index behind the constraint also serves the overlap queries of availability.
- Tests run on PostgreSQL, never SQLite: the guarantee under test does not exist in SQLite.
