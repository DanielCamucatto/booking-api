<?php

declare(strict_types=1);

namespace App\Booking;

use App\Booking\Exceptions\BookingStateConflict;
use App\Booking\Exceptions\IdempotencyKeyReused;
use App\Booking\Exceptions\InvalidBookingTime;
use App\Booking\Exceptions\SlotUnavailable;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Booking lifecycle. The overlap rule itself is the database's exclusion constraint;
 * this class turns its violation into a domain error. Times come from the application
 * clock (Date::now()), never from the database's now(), so there is one clock to reason about.
 */
final class Bookings
{
    private const string EXCLUSION_VIOLATION = '23P01';

    public function __construct(private readonly Schedule $schedule) {}

    public function create(User $user, Resource $resource, Interval $interval, string $key, string $requestHash): Created
    {
        $now = Date::now();
        $reason = $this->schedule->whyNot($resource, $interval, $now);
        if ($reason !== null) {
            throw new InvalidBookingTime($reason);
        }

        try {
            return DB::transaction(function () use ($user, $resource, $interval, $key, $requestHash, $now): Created {
                // Claim the key. A concurrent request with the same key blocks here until this
                // transaction ends, then finds the row and replays it. If this transaction rolls
                // back, the claim disappears with it and a retry starts over.
                $claimed = DB::table('idempotency_keys')->insertOrIgnore([
                    'user_id' => $user->id,
                    'key' => $key,
                    'request_hash' => $requestHash,
                    'created_at' => $now,
                ]);
                if ($claimed === 0) {
                    return $this->replay($user, $key, $requestHash);
                }

                // Holds past their expiry stop blocking now, not when the scheduler gets to them.
                Booking::query()
                    ->where('resource_id', $resource->id)
                    ->where('status', BookingStatus::Held)
                    ->where('expires_at', '<=', $now)
                    ->where(fn (Builder $q) => $this->overlapping($q, $interval))
                    ->update(['status' => BookingStatus::Expired, 'updated_at' => $now]);

                $booking = Booking::query()->create([
                    'resource_id' => $resource->id,
                    'user_id' => $user->id,
                    'starts_at' => $interval->start,
                    'ends_at' => $interval->end,
                    'status' => BookingStatus::Held,
                    'expires_at' => $now->addMinutes(config()->integer('booking.hold_minutes')),
                ]);
                DB::table('idempotency_keys')
                    ->where(['user_id' => $user->id, 'key' => $key])
                    ->update(['booking_id' => $booking->id]);

                return new Created($booking, replayed: false);
            });
        } catch (QueryException $e) {
            if ($e->getCode() === self::EXCLUSION_VIOLATION) {
                throw new SlotUnavailable($this->firstConflict($resource, $interval));
            }
            throw $e;
        }
    }

    public function confirm(Booking $booking): Booking
    {
        $now = Date::now();
        // One conditional UPDATE: a hold that expires at the same instant cannot also be confirmed.
        $done = Booking::query()
            ->whereKey($booking->id)
            ->where('status', BookingStatus::Held)
            ->where('expires_at', '>', $now)
            ->update(['status' => BookingStatus::Confirmed, 'confirmed_at' => $now, 'updated_at' => $now]);

        $booking->refresh();
        if ($done === 0) {
            throw new BookingStateConflict(match (true) {
                $booking->status === BookingStatus::Held => "The hold expired at {$booking->expires_at?->toIso8601ZuluString()}.",
                default => "Only a held booking can be confirmed; this one is {$booking->status->value}.",
            });
        }
        $booking->user->notify(new BookingConfirmed($booking));

        return $booking;
    }

    public function cancel(Booking $booking): Booking
    {
        $now = Date::now();
        $done = Booking::query()
            ->whereKey($booking->id)
            ->whereIn('status', BookingStatus::blocking())
            ->where('starts_at', '>', $now)
            ->update(['status' => BookingStatus::Cancelled, 'cancelled_at' => $now, 'updated_at' => $now]);

        $booking->refresh();
        if ($done === 0) {
            throw new BookingStateConflict(
                $booking->starts_at->lessThanOrEqualTo($now)
                    ? 'A booking that has started cannot be cancelled.'
                    : "This booking is already {$booking->status->value}."
            );
        }

        return $booking;
    }

    /** Housekeeping: mark holds past their expiry. Correctness does not depend on it. */
    public function expireHolds(?CarbonImmutable $now = null): int
    {
        $now ??= Date::now();

        return Booking::query()
            ->where('status', BookingStatus::Held)
            ->where('expires_at', '<=', $now)
            ->update(['status' => BookingStatus::Expired, 'updated_at' => $now]);
    }

    /** @return list<Interval> intervals that block new bookings on a local date */
    public function taken(Resource $resource, CarbonImmutable $localDate): array
    {
        $now = Date::now();
        $day = new Interval($localDate->startOfDay(), $localDate->addDay()->startOfDay());

        return array_values(Booking::query()
            ->where('resource_id', $resource->id)
            ->where(fn (Builder $q) => $this->overlapping($q, $day))
            ->where(fn (Builder $q) => $q
                ->where('status', BookingStatus::Confirmed)
                ->orWhere(fn (Builder $q) => $q->where('status', BookingStatus::Held)->where('expires_at', '>', $now)))
            ->get(['starts_at', 'ends_at'])
            ->map(fn (Booking $b): Interval => new Interval($b->starts_at, $b->ends_at))
            ->all());
    }

    private function replay(User $user, string $key, string $requestHash): Created
    {
        $row = DB::table('idempotency_keys')->where(['user_id' => $user->id, 'key' => $key])->first();
        if ($row === null || $row->request_hash !== $requestHash || ! is_string($row->booking_id)) {
            throw new IdempotencyKeyReused;
        }

        return new Created(Booking::query()->whereKey($row->booking_id)->firstOrFail(), replayed: true);
    }

    /** @param Builder<Booking> $query */
    private function overlapping(Builder $query, Interval $interval): void
    {
        $query->whereRaw(
            "tstzrange(starts_at, ends_at, '[)') && tstzrange(?, ?, '[)')",
            [$interval->start, $interval->end],
        );
    }

    private function firstConflict(Resource $resource, Interval $interval): ?Interval
    {
        $b = Booking::query()
            ->where('resource_id', $resource->id)
            ->whereIn('status', BookingStatus::blocking())
            ->where(fn (Builder $q) => $this->overlapping($q, $interval))
            ->orderBy('starts_at')
            ->first(['starts_at', 'ends_at']);

        return $b ? new Interval($b->starts_at, $b->ends_at) : null;
    }
}
