<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Booking\Bookings;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Resources\BookingData;
use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class BookingController
{
    public function __construct(private readonly Bookings $bookings) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return BookingData::collection(
            $this->user($request)->bookings()->orderByDesc('starts_at')->cursorPaginate(50)
        );
    }

    public function show(Request $request, string $booking): BookingData
    {
        return new BookingData($this->own($request, $booking));
    }

    public function store(StoreBookingRequest $request): JsonResponse
    {
        $result = $this->bookings->create(
            $this->user($request),
            Resource::query()->with('openingHours')->findOrFail($request->integer('resource_id')),
            $request->requestedInterval(),
            $request->idempotencyKey(),
            $request->fingerprint(),
        );

        return (new BookingData($result->booking))
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('bookings.show', $result->booking->id))
            ->header('Idempotent-Replayed', $result->replayed ? 'true' : 'false');
    }

    public function confirm(Request $request, string $booking): BookingData
    {
        return new BookingData($this->bookings->confirm($this->own($request, $booking)));
    }

    public function cancel(Request $request, string $booking): BookingData
    {
        return new BookingData($this->bookings->cancel($this->own($request, $booking)));
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        return $user instanceof User ? $user : throw new AuthenticationException;
    }

    /** Another user's booking is a 404, not a 403: its existence is not disclosed. */
    private function own(Request $request, string $id): Booking
    {
        return $this->user($request)->bookings()->findOrFail($id);
    }
}
