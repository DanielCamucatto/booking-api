<?php

declare(strict_types=1);

use App\Enums\BookingStatus;
use App\Models\Booking;

beforeEach(fn () => actingAsUser());

it('creates a hold that expires', function (): void {
    $this->freezeTime();
    $room = room();

    $response = book($room, '10:00', '11:00')
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.status', 'held')
        ->assertJsonPath('data.starts_at', substr(tomorrowAt('13:00'), 0, 10).'T13:00:00Z')
        ->assertJsonPath('data.expires_at', now()->addMinutes(10)->toIso8601ZuluString());

    expect($response->headers->get('Location'))->toEndWith('/api/bookings/'.$response->json('data.id'));
});

it('refuses an overlapping booking with the conflicting interval', function (): void {
    $room = room();
    book($room, '10:00', '11:00')->assertCreated();

    book($room, '10:30', '11:30')
        ->assertStatus(409)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', '/problems/slot-unavailable')
        ->assertJsonPath('conflict.starts_at', substr(tomorrowAt('13:00'), 0, 10).'T13:00:00Z');

    expect(Booking::query()->count())->toBe(1);
});

it('allows back-to-back bookings and other resources', function (): void {
    $room = room();
    book($room, '10:00', '11:00')->assertCreated();
    book($room, '11:00', '12:00')->assertCreated();
    book($room, '09:00', '10:00')->assertCreated();
    book(room(), '10:00', '11:00')->assertCreated();
});

it('does not let cancelled or expired bookings block the slot', function (string $status): void {
    $room = room();
    Booking::factory()->for($room)->create([
        'starts_at' => tomorrowAt('10:00'),
        'ends_at' => tomorrowAt('11:00'),
        'status' => $status,
        'expires_at' => now(),
    ]);

    book($room, '10:00', '11:00')->assertCreated();
})->with(['cancelled', 'expired']);

it('validates the request', function (array $body, string $field): void {
    book(room(), '10:00', '11:00', overrides: $body)
        ->assertUnprocessable()
        ->assertJsonPath('type', '/problems/validation-error')
        ->assertJsonStructure(['errors' => [$field]]);
})->with([
    'no offset' => [['starts_at' => '2030-01-01T10:00:00'], 'starts_at'],
    'end before start' => [['ends_at' => '2030-01-01T09:00:00Z', 'starts_at' => '2030-01-01T10:00:00Z'], 'ends_at'],
    'unknown resource' => [['resource_id' => 999999], 'resource_id'],
]);

it('requires an Idempotency-Key header', function (): void {
    $this->postJson('/api/bookings', ['resource_id' => room()->id, 'starts_at' => tomorrowAt('10:00'), 'ends_at' => tomorrowAt('11:00')])
        ->assertUnprocessable()
        ->assertJsonPath('errors.idempotency_key.0', 'Send an Idempotency-Key header so the request can be retried safely.');
});

it('checks the business rules of the resource', function (string $from, string $to, string $message): void {
    book(room(), $from, $to)
        ->assertUnprocessable()
        ->assertJsonPath('type', '/problems/invalid-booking-time')
        ->assertJsonPath('detail', fn (string $detail) => str_contains($detail, $message));
})->with([
    'before opening' => ['07:30', '08:30', 'not open'],
    'after closing' => ['21:30', '22:30', 'not open'],
    'too short' => ['10:00', '10:15', 'between 30 and 240'],
    'too long' => ['08:00', '12:30', 'between 30 and 240'],
    'off the grid' => ['10:10', '11:10', '30-minute grid'],
]);

it('refuses bookings in the past', function (): void {
    $room = room();
    $from = tomorrowAt('10:00');
    $to = tomorrowAt('11:00');
    $this->travelTo(now()->addDays(2));

    book($room, '10:00', '11:00', overrides: ['starts_at' => $from, 'ends_at' => $to])
        ->assertUnprocessable()
        ->assertJsonPath('detail', 'The booking must start in the future.');
});

it('requires authentication', function (): void {
    $this->app['auth']->forgetGuards();

    $this->postJson('/api/bookings', [])->assertUnauthorized()->assertJsonPath('type', '/problems/unauthenticated');
});

it('stores every active booking as held or confirmed only', function (): void {
    book(room(), '10:00', '11:00');

    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Held);
});
