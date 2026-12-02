<?php

declare(strict_types=1);

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

it('stores the instant, not the wall-clock time, of dates in other zones', function (): void {
    // Laravel's default date format drops the offset: 10:00-03:00 would be stored as 10:00 UTC.
    $booking = Booking::factory()->create([
        'starts_at' => CarbonImmutable::parse('2030-01-01T10:00:00-03:00'),
        'ends_at' => '2030-01-01T11:00:00-03:00',
    ]);

    $stored = DB::selectOne("SELECT to_char(starts_at AT TIME ZONE 'UTC', 'HH24:MI') AS s, to_char(ends_at AT TIME ZONE 'UTC', 'HH24:MI') AS e FROM bookings WHERE id = ?", [$booking->id]);

    expect([$stored->s, $stored->e])->toBe(['13:00', '14:00']);
});
