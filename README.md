# booking-api

[![CI](https://github.com/DanielCamucatto/booking-api/actions/workflows/ci.yml/badge.svg)](https://github.com/DanielCamucatto/booking-api/actions/workflows/ci.yml)

An HTTP API to book shared resources (rooms, courts, a professional's agenda) by time interval, built with Laravel 13 on PHP 8.5 and PostgreSQL 18, where **two people can never book the same slot**, whatever the number of simultaneous requests.

```
$ tests/concurrency.sh
› 50 concurrent requests for the same slot, each with its own key
  201×1 409×49
› 20 concurrent retries of one request (same Idempotency-Key)
  201×20, distinct bookings: 1
✓ no double booking, retries are safe
```

CI runs this against the production image on every push.

## Guarantees and how they are kept

| Guarantee | Mechanism | Proven by |
| --- | --- | --- |
| No overlapping bookings, even under concurrency or direct SQL writes | PostgreSQL exclusion constraint on `tstzrange(starts_at, ends_at)` per resource, for active bookings only ([ADR 0001](docs/adr/0001-exclusion-constraint.md)) | `tests/concurrency.sh`; [`ConstraintTest`](tests/Feature/ConstraintTest.php) writes overlapping rows with raw SQL |
| A retried request never books twice | `Idempotency-Key` claimed in the same transaction as the booking ([ADR 0002](docs/adr/0002-idempotency-in-the-same-transaction.md)) | 20 concurrent retries → one booking; [`IdempotencyTest`](tests/Feature/IdempotencyTest.php) |
| A hold that is not confirmed in 10 minutes frees the slot, with or without the scheduler | expired holds are released inside the insert transaction; a scheduled command cleans up the rest | [`LifecycleTest`](tests/Feature/LifecycleTest.php) moves the clock forward |
| A hold cannot be confirmed after it expires | one conditional `UPDATE … WHERE status = 'held' AND expires_at > ?` | `LifecycleTest` |
| Opening hours are right in every time zone, on days with 23 or 25 hours | local hours converted per date in one class; one application clock in UTC ([ADR 0003](docs/adr/0003-one-clock.md)) | [`ResourcesTest`](tests/Feature/ResourcesTest.php) on New York's spring-forward day |

Read the [design](docs/design.md), written before the code, for the state machine and the reasoning.

## Run it

Requirements: Docker. PHP and Composer run inside the containers.

```bash
docker compose up -d
docker compose exec app composer install
docker compose exec app cp .env.example .env
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed     # users ana@ and bruno@example.com, password "password"
tests/concurrency.sh                                   # against http://localhost:8010
```

```bash
TOKEN=$(curl -s -X POST localhost:8010/api/tokens -H 'Accept: application/json' \
  -d email=ana@example.com -d password=password -d device_name=cli | jq -r .token)

curl -s localhost:8010/api/resources/1/availability?date=2027-03-01 -H "Authorization: Bearer $TOKEN"

curl -s -X POST localhost:8010/api/bookings -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' -H 'Idempotency-Key: 7f1c2e' \
  -d '{"resource_id":1,"starts_at":"2027-03-01T10:00:00-03:00","ends_at":"2027-03-01T11:00:00-03:00"}'
```

## API

| Method and path | Result |
| --- | --- |
| `POST /api/tokens` | Sanctum token for `email`, `password`, `device_name` (6 attempts per minute) |
| `GET /api/resources`, `GET /api/resources/{id}` | resources with time zone, slot grid, durations and weekly opening hours |
| `GET /api/resources/{id}/availability?date=YYYY-MM-DD` | free intervals on that local date |
| `POST /api/bookings` | `201` hold, `409` overlap, `422` invalid; requires `Idempotency-Key` |
| `GET /api/bookings`, `GET /api/bookings/{id}` | the user's own bookings (others' are `404`, not `403`) |
| `POST /api/bookings/{id}/confirm` | `200` confirmed and a queued e-mail; `409` if the hold expired |
| `POST /api/bookings/{id}/cancel` | `200` cancelled; `409` if already finished or started |

Times are ISO 8601 with an offset in requests and UTC in responses. Errors are [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) problem details:

```json
{
  "type": "/problems/slot-unavailable",
  "title": "Slot unavailable",
  "status": 409,
  "detail": "Another booking already holds part of this interval.",
  "conflict": { "starts_at": "2027-03-01T13:00:00Z", "ends_at": "2027-03-01T14:00:00Z" }
}
```

## Quality

```bash
docker compose exec app vendor/bin/pest              # 45 tests on PostgreSQL, 97% coverage
docker compose exec app vendor/bin/phpstan analyse   # level max (Larastan)
docker compose exec app vendor/bin/pint --test
```

- Feature tests run on PostgreSQL, never SQLite: the main guarantee is a PostgreSQL constraint.
- Architecture tests (Pest): strict types everywhere, the domain (`App\Booking`) does not depend on HTTP, controllers do not query the database directly, Pest's PHP and security presets.
- CI: Composer audit, Pint, PHPStan at the maximum level, tests with a 90% coverage floor, then the production image: migrations, seed, the concurrency proof, Trivy scan, and a push to GitHub Container Registry from `main`.

## Production image

`docker compose -f compose.prod.yaml up -d --build --wait` runs what CI tests: FrankenPHP (PHP inside the Caddy web server, one process instead of nginx + FPM) on Alpine, no Composer or dev dependencies, OPcache without timestamp checks, a non-root user, no extra capabilities, a health check on `/up`, and no fixable high or critical vulnerabilities.

## Layout

```
app/Booking/            the domain: Bookings (lifecycle), Schedule (local time), Interval, exceptions
app/Http/               controllers, form requests, JSON resources, RFC 9457 rendering
app/Notifications/      BookingConfirmed (queued, after commit)
database/migrations/    the constraints live here
tests/Feature/          HTTP and database behaviour
tests/Arch/             architecture rules
tests/concurrency.sh    the concurrency proof
docs/                   design and ADRs
```

## Author

Built by [Daniel Camuçatto](https://danielcamucatto.dev.br/?utm_source=github&utm_medium=readme&utm_campaign=booking-api), who writes about software engineering and security with AI agents at [danielcamucatto.dev.br/artigos](https://danielcamucatto.dev.br/artigos/?utm_source=github&utm_medium=readme&utm_campaign=booking-api) (pt-BR).

## License

MIT
