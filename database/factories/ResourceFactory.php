<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Resource;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Resource> */
final class ResourceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'Room '.fake()->unique()->numberBetween(1, 9999),
            'timezone' => 'America/Sao_Paulo',
            'slot_minutes' => 30,
            'min_minutes' => 30,
            'max_minutes' => 240,
        ];
    }

    /** Open every day between two local times. */
    public function open(string $from = '08:00', string $to = '22:00'): self
    {
        return $this->afterCreating(function (Resource $resource) use ($from, $to): void {
            foreach (range(1, 7) as $weekday) {
                $resource->openingHours()->create(['weekday' => $weekday, 'opens_at' => $from, 'closes_at' => $to]);
            }
        });
    }
}
