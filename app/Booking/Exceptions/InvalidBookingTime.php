<?php

declare(strict_types=1);

namespace App\Booking\Exceptions;

final class InvalidBookingTime extends BookingException
{
    public function status(): int
    {
        return 422;
    }

    public function type(): string
    {
        return 'invalid-booking-time';
    }
}
