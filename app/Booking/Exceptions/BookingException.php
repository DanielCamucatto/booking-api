<?php

declare(strict_types=1);

namespace App\Booking\Exceptions;

use RuntimeException;

/** A business rule refused the request. Rendered as RFC 9457 problem details. */
abstract class BookingException extends RuntimeException
{
    abstract public function status(): int;

    abstract public function type(): string;

    /** @return array<string, mixed> */
    public function extensions(): array
    {
        return [];
    }
}
