<?php

declare(strict_types=1);

namespace App\Booking\Exceptions;

use App\Booking\Interval;

final class SlotUnavailable extends BookingException
{
    public function __construct(public readonly ?Interval $conflict)
    {
        parent::__construct('Another booking already holds part of this interval.');
    }

    public function status(): int
    {
        return 409;
    }

    public function type(): string
    {
        return 'slot-unavailable';
    }

    public function extensions(): array
    {
        return $this->conflict ? ['conflict' => $this->conflict->toArray()] : [];
    }
}
