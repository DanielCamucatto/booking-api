<?php

declare(strict_types=1);

namespace App\Enums;

enum BookingStatus: string
{
    case Held = 'held';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /** @return list<string> the statuses the no-overlap constraint covers */
    public static function blocking(): array
    {
        return [self::Held->value, self::Confirmed->value];
    }
}
