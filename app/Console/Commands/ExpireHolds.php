<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Booking\Bookings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('bookings:expire-holds')]
#[Description('Mark holds past their expiry as expired (housekeeping; new bookings do not depend on it)')]
final class ExpireHolds extends Command
{
    public function handle(Bookings $bookings): int
    {
        $this->info("{$bookings->expireHolds()} holds expired.");

        return self::SUCCESS;
    }
}
