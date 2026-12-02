<?php

declare(strict_types=1);

namespace App\Booking\Exceptions;

/** The booking is not in a state that allows the transition (an expired hold, a past booking). */
final class BookingStateConflict extends BookingException
{
    public function status(): int
    {
        return 409;
    }

    public function type(): string
    {
        return 'booking-state-conflict';
    }
}
