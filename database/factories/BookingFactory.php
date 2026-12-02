<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Date;

/** @extends Factory<Booking> */
final class BookingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $start = Date::now()->addDay()->setTime(10, 0);

        return [
            'resource_id' => Resource::factory(),
            'user_id' => User::factory(),
            'starts_at' => $start,
            'ends_at' => $start->addHour(),
            'status' => BookingStatus::Confirmed,
            'expires_at' => null,
        ];
    }
}
