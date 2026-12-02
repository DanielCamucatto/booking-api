#!/usr/bin/env bash
# Concurrent requests against a running server and its PostgreSQL. See docs/design.md, "Proof".
#   BASE_URL=http://localhost:8010 tests/concurrency.sh
# Needs the demo users and resources (php artisan db:seed).
set -euo pipefail

BASE_URL=${BASE_URL:-http://localhost:8010}
N=${N:-50}
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

token=$(curl -sf -X POST "$BASE_URL/api/tokens" -H 'Accept: application/json' \
  -d email=ana@example.com -d password=password -d device_name=concurrency | jq -r .token)
date=$(TZ=America/Sao_Paulo date -d "+$((RANDOM % 300 + 2)) days" +%F)  # a fresh day on every run

post() { # key start end → writes "<status> <booking id>"
  curl -s -o "$work/$1-$RANDOM$RANDOM.json" -w '%{http_code}\n' -X POST "$BASE_URL/api/bookings" \
    -H "Authorization: Bearer $token" -H 'Accept: application/json' -H 'Content-Type: application/json' \
    -H "Idempotency-Key: $1" \
    -d "{\"resource_id\":2,\"starts_at\":\"${date}T$2:00-03:00\",\"ends_at\":\"${date}T$3:00-03:00\"}"
}
export -f post; export BASE_URL token date work

echo "› $N concurrent requests for the same slot, each with its own key"
codes=$(seq "$N" | xargs -P "$N" -I{} bash -c 'post "slot-{}-$date" 18:00 19:00' | sort | uniq -c | awk '{print $2 "×" $1}' | xargs)
echo "  $codes"
[[ "$codes" == "201×1 409×$((N - 1))" ]] || { echo "✗ expected exactly one 201"; exit 1; }

echo "› 20 concurrent retries of one request (same Idempotency-Key)"
rm -f "$work"/*.json
codes=$(seq 20 | xargs -P 20 -I{} bash -c 'post "retry-$date" 20:00 21:00' | sort | uniq -c | awk '{print $2 "×" $1}' | xargs)
ids=$(jq -r .data.id "$work"/*.json | sort -u | wc -l)
echo "  $codes, distinct bookings: $ids"
[[ "$codes" == "201×20" && "$ids" == 1 ]] || { echo "✗ expected 20 × 201 for a single booking"; exit 1; }

echo "✓ no double booking, retries are safe"
