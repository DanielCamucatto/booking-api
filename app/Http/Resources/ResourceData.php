<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OpeningHour;
use App\Models\Resource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Resource */
final class ResourceData extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'timezone' => $this->timezone,
            'slot_minutes' => $this->slot_minutes,
            'min_minutes' => $this->min_minutes,
            'max_minutes' => $this->max_minutes,
            'opening_hours' => $this->openingHours->map(fn (OpeningHour $h): array => [
                'weekday' => $h->weekday,
                'opens_at' => substr($h->opens_at, 0, 5),
                'closes_at' => substr($h->closes_at, 0, 5),
            ])->values(),
        ];
    }
}
