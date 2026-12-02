<?php

declare(strict_types=1);

return [
    // How long a new booking blocks its slot before it must be confirmed.
    'hold_minutes' => (int) env('BOOKING_HOLD_MINUTES', 10),
];
