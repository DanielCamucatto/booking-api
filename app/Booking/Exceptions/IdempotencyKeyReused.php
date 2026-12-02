<?php

declare(strict_types=1);

namespace App\Booking\Exceptions;

final class IdempotencyKeyReused extends BookingException
{
    public function __construct()
    {
        parent::__construct('This Idempotency-Key was already used with a different request body.');
    }

    public function status(): int
    {
        return 422;
    }

    public function type(): string
    {
        return 'idempotency-key-reused';
    }
}
