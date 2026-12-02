<?php

declare(strict_types=1);

namespace App\Booking;

use App\Models\OpeningHour;
use App\Models\Resource;
use Carbon\CarbonImmutable;

/**
 * Opening hours are stored in the resource's local time; everything else is UTC.
 * This class is the only place where the two meet.
 */
final class Schedule
{
    /** @return list<Interval> the opening intervals of a local date, in UTC */
    public function openingIntervals(Resource $resource, CarbonImmutable $localDate): array
    {
        $date = $localDate->format('Y-m-d');
        $weekday = $localDate->isoWeekday();

        return array_values($resource->openingHours
            ->filter(fn (OpeningHour $h): bool => $h->weekday === $weekday)
            ->map(fn (OpeningHour $h): Interval => new Interval(
                // A local time that does not exist (skipped by a DST change) moves forward.
                CarbonImmutable::parse("{$date} {$h->opens_at}", $resource->timezone),
                CarbonImmutable::parse("{$date} {$h->closes_at}", $resource->timezone),
            ))
            ->all());
    }

    /** Null when the interval can be booked, otherwise the reason. */
    public function whyNot(Resource $resource, Interval $interval, CarbonImmutable $now): ?string
    {
        if ($interval->start->lessThan($now)) {
            return 'The booking must start in the future.';
        }
        $minutes = $interval->minutes();
        if ($minutes < $resource->min_minutes || $minutes > $resource->max_minutes) {
            return "The booking must last between {$resource->min_minutes} and {$resource->max_minutes} minutes.";
        }
        $localStart = $interval->start->setTimezone($resource->timezone);
        $sinceMidnight = $localStart->hour * 60 + $localStart->minute;
        if ($localStart->second !== 0 || $sinceMidnight % $resource->slot_minutes !== 0 || $minutes % $resource->slot_minutes !== 0) {
            return "Bookings start and end on a {$resource->slot_minutes}-minute grid in local time ({$resource->timezone}).";
        }
        foreach ($this->openingIntervals($resource, $localStart->startOfDay()) as $open) {
            if ($open->contains($interval)) {
                return null;
            }
        }

        return "The resource is not open for the whole interval ({$resource->timezone}).";
    }

    /**
     * Free intervals of a local date: opening intervals minus blocking bookings.
     *
     * @param  list<Interval>  $taken
     * @return list<Interval>
     */
    public function free(Resource $resource, CarbonImmutable $localDate, array $taken): array
    {
        usort($taken, fn (Interval $a, Interval $b): int => $a->start <=> $b->start);
        $free = [];
        foreach ($this->openingIntervals($resource, $localDate) as $open) {
            $cursor = $open->start;
            foreach ($taken as $t) {
                if (! $t->overlaps($open)) {
                    continue;
                }
                if ($t->start->greaterThan($cursor)) {
                    $free[] = new Interval($cursor, $t->start);
                }
                $cursor = $t->end->max($cursor);
            }
            if ($cursor->lessThan($open->end)) {
                $free[] = new Interval($cursor, $open->end);
            }
        }

        return $free;
    }
}
