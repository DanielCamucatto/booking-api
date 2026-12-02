<?php

declare(strict_types=1);

namespace App\Booking;

use App\Models\Booking;

/** The result of a create request: a new booking, or the one an earlier request with the same key made. */
final readonly class Created
{
    public function __construct(public Booking $booking, public bool $replayed) {}
}
