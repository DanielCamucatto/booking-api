<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\Bookings;
use App\Booking\Interval;
use App\Booking\Schedule;
use App\Http\Resources\ResourceData;
use App\Models\Resource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

final class ResourceController
{
    public function index(): AnonymousResourceCollection
    {
        return ResourceData::collection(Resource::query()->with('openingHours')->orderBy('id')->get());
    }

    public function show(Resource $resource): ResourceData
    {
        return new ResourceData($resource->load('openingHours'));
    }

    /** Free intervals on a date in the resource's local time. */
    public function availability(Request $request, Resource $resource, Schedule $schedule, Bookings $bookings): JsonResponse
    {
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $day = $request->string('date')->toString();
        $resource->load('openingHours');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $day, $resource->timezone)
            ?: throw ValidationException::withMessages(['date' => 'Use YYYY-MM-DD.']);

        return new JsonResponse([
            'resource_id' => $resource->id,
            'date' => $day,
            'timezone' => $resource->timezone,
            'free' => array_map(
                fn (Interval $i): array => $i->toArray(),
                $schedule->free($resource, $date, $bookings->taken($resource, $date)),
            ),
        ]);
    }
}
