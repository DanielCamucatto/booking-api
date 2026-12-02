<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Demo data. No factories, so it also runs in the production image (no dev dependencies). */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['ana@example.com' => 'Ana', 'bruno@example.com' => 'Bruno'] as $email => $name) {
            User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make('password')]);
        }

        $rooms = [
            ['Meeting room Paulista', 'America/Sao_Paulo', '08:00', '20:00'],
            ['Tennis court 1', 'America/Sao_Paulo', '06:00', '23:00'],
            ['Studio Brooklyn', 'America/New_York', '00:00', '23:59'],
        ];
        foreach ($rooms as [$name, $timezone, $opens, $closes]) {
            $resource = Resource::query()->firstOrCreate(['name' => $name], ['timezone' => $timezone]);
            foreach (range(1, 7) as $weekday) {
                $resource->openingHours()->firstOrCreate(['weekday' => $weekday, 'opens_at' => $opens], ['closes_at' => $closes]);
            }
        }
    }
}
