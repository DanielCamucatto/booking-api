# 3. One clock: the application's, in UTC

Date: 2026-12-02. Status: accepted.

## Context

Holds expire, bookings must start in the future, and opening hours are local times in different zones. Mixing the database's `now()` with PHP's clock gives two sources of truth and makes expiry impossible to test without waiting.

## Decision

- Every time decision uses the application clock (`Date::now()`), passed into queries as a parameter. Tests move it with `travel()`.
- Instants are `timestamptz` and UTC everywhere: the app time zone, the database session time zone, the API output.
- The API accepts only ISO 8601 with an explicit offset.
- Local time exists in one class, `Schedule`, which turns a resource's opening hours on a local date into UTC intervals.
- Models write dates with their offset (`Y-m-d H:i:sP`). Laravel's default format drops it, which stored `10:00-03:00` as `10:00 UTC`; a regression test covers it.

## Consequences

- Expiry and "in the past" are deterministic in tests.
- Days with 23 or 25 hours are handled by converting local opening hours per date; tested on the New York spring-forward day.
