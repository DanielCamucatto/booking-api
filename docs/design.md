# Design

Written before the code. When the code disagrees with this document, one of them is wrong and gets fixed in the same pull request.

## Goal

An HTTP API to book shared resources (meeting rooms, sports courts, a professional's agenda) by time interval, with these guarantees:

1. **No double booking.** Two active bookings of the same resource never overlap, whatever the number of concurrent requests or application instances.
2. **Safe retries.** A client that repeats `POST /bookings` after a timeout gets the original booking back, never a second one.
3. **Holds expire.** A booking starts as a hold for 10 minutes and must be confirmed; an expired hold stops blocking the slot without anyone cleaning it up first.
4. **Local time is right.** Opening hours are in the resource's own time zone, including days when clocks change.

## Why the database enforces the rule

The usual implementation checks for overlaps and then inserts. Between the check and the insert another request can do the same, and both succeed: a race that tests on one connection never show. Locking the resource row serializes all bookings of a resource, works only if every code path remembers to lock, and does nothing for writes that bypass the application.

PostgreSQL can state the rule itself:

```sql
EXCLUDE USING gist (resource_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)
  WHERE (status IN ('held', 'confirmed'))
```

Two active rows of the same resource whose half-open intervals overlap cannot both exist; the second insert fails with SQLSTATE `23P01`, which the API turns into `409 Conflict` with the conflicting interval. Back-to-back bookings (10:00–11:00 and 11:00–12:00) are allowed because the intervals are half-open. The application still checks opening hours and durations, but the overlap rule lives in one place that nothing can bypass. See [ADR 0001](adr/0001-exclusion-constraint.md).

## Holds

```
            POST /bookings                POST /bookings/{id}/confirm
  (none) ─────────────────▶  held  ─────────────────────────────────▶ confirmed
                              │  │                                        │
          expires_at passes   │  │ POST /bookings/{id}/cancel             │ POST …/cancel
                              ▼  ▼                                        ▼
                          expired  cancelled  ◀─────────────────────────────
```

The exclusion constraint cannot use `now()`, so an expired hold is still `held` in the table until something changes it. Two mechanisms, so correctness never depends on a scheduler:

- **On the write path**: in the same transaction as the insert, holds of that resource that overlap the requested interval and whose `expires_at` has passed are marked `expired` first.
- **In the background**: `bookings:expire-holds` runs every minute, for clean data and correct listings.

Confirming an expired hold returns `409`.

## Idempotency

`POST /bookings` requires an `Idempotency-Key` header (1–255 characters), scoped to the user.

- The key, a SHA-256 of what defines the booking (resource and instants) and the booking id are stored in the same transaction as the booking. See [ADR 0002](adr/0002-idempotency-in-the-same-transaction.md).
- Same key and same request: the same booking is returned with `201` and `Idempotent-Replayed: true`.
- Same key, different body: `422`.
- Two concurrent requests with the same key: the second waits on the key's primary key and then replays the first response.

## Time

- Every time decision uses the application clock, passed to queries as a parameter, never the database's `now()`: one clock, and tests can move it. See [ADR 0003](adr/0003-one-clock.md).
- Timestamps are `timestamptz`, stored in UTC; the API accepts ISO 8601 with an offset and answers in UTC.
- A resource has an IANA time zone and weekly opening hours in local time (`08:00–22:00` on Mondays). Validation converts the requested interval to the resource's zone; a booking must fit inside one opening interval on its local date.
- Availability for a local date is computed from the opening hours of that date in the resource's zone minus active bookings, so on a day with 23 or 25 hours the answer is still right.

## API

| Method and path | Who | Result |
| --- | --- | --- |
| `POST /api/tokens` | anyone with credentials | Sanctum personal access token |
| `GET /api/resources` · `GET /api/resources/{id}` | authenticated | resources with opening hours |
| `GET /api/resources/{id}/availability?date=` | authenticated | free intervals on a local date |
| `POST /api/bookings` | authenticated, `Idempotency-Key` | `201` held booking, `409` overlap, `422` invalid |
| `GET /api/bookings` · `GET /api/bookings/{id}` | the booking's owner | own bookings |
| `POST /api/bookings/{id}/confirm` | owner | `200` confirmed, `409` expired or not held |
| `POST /api/bookings/{id}/cancel` | owner | `200` cancelled, `409` already finished |

Errors follow RFC 9457 (`application/problem+json`). Confirmation sends a notification through the queue, dispatched after the transaction commits.

## Proof

| Claim | Test |
| --- | --- |
| No double booking under concurrency | 50 parallel HTTP requests for the same slot against the real server and PostgreSQL: exactly one `201`, 49 `409` (`tests/concurrency.sh`, in CI) |
| The constraint, not the code, is what protects | a test inserts overlapping rows directly with SQL and expects `23P01` |
| Back-to-back and cancelled bookings do not conflict | feature tests |
| Expired holds stop blocking without the scheduler | feature test with the clock moved forward |
| Retries are safe | same key twice, same key with another body, concurrent same key |
| Time zones | opening hours and availability on a DST change day in `America/New_York` |
| Structure | Pest architecture tests; PHPStan at the maximum level |

## Out of scope

Recurring bookings, payments, waiting lists, a front end.
