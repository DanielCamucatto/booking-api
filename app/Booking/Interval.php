<?php

declare(strict_types=1);

namespace App\Booking;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** A half-open time interval [start, end), always held in UTC. */
final readonly class Interval
{
    public CarbonImmutable $start;

    public CarbonImmutable $end;

    public function __construct(CarbonImmutable $start, CarbonImmutable $end)
    {
        if (! $start->lessThan($end)) {
            throw new InvalidArgumentException('An interval must end after it starts.');
        }
        $this->start = $start->utc();
        $this->end = $end->utc();
    }

    public function minutes(): int
    {
        return (int) $this->start->diffInMinutes($this->end);
    }

    public function overlaps(self $other): bool
    {
        return $this->start->lessThan($other->end) && $other->start->lessThan($this->end);
    }

    public function contains(self $other): bool
    {
        return $this->start->lessThanOrEqualTo($other->start) && $other->end->lessThanOrEqualTo($this->end);
    }

    /** @return array{starts_at: string, ends_at: string} */
    public function toArray(): array
    {
        return ['starts_at' => $this->start->toIso8601ZuluString(), 'ends_at' => $this->end->toIso8601ZuluString()];
    }
}
