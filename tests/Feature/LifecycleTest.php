<?php

declare(strict_types=1);

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\BookingConfirmed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

it('confirms a hold and notifies the user through the queue', function (): void {
    Notification::fake();
    $user = actingAsUser();
    $id = book(room(), '10:00', '11:00')->json('data.id');

    $this->postJson("/api/bookings/{$id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed');

    Notification::assertSentTo($user, BookingConfirmed::class, fn (BookingConfirmed $n): bool => $n->booking->id === $id);
    expect(new BookingConfirmed(Booking::query()->findOrFail($id)))->toBeInstanceOf(ShouldQueue::class);
});

it('lets an expired hold free the slot without the scheduler', function (): void {
    actingAsUser();
    $room = room();
    $id = book($room, '10:00', '11:00')->json('data.id');

    $this->travel(11)->minutes();

    book($room, '10:00', '11:00')->assertCreated();
    expect(Booking::query()->findOrFail($id)->status)->toBe(BookingStatus::Expired);
});

it('refuses to confirm an expired hold', function (): void {
    actingAsUser();
    $id = book(room(), '10:00', '11:00')->json('data.id');
    $this->travel(10)->minutes();

    $this->postJson("/api/bookings/{$id}/confirm")
        ->assertStatus(409)
        ->assertJsonPath('type', '/problems/booking-state-conflict')
        ->assertJsonPath('detail', fn (string $d) => str_starts_with($d, 'The hold expired at'));
});

it('cancels held and confirmed bookings, once', function (): void {
    actingAsUser();
    $id = book(room(), '10:00', '11:00')->json('data.id');
    $this->postJson("/api/bookings/{$id}/confirm")->assertOk();

    $this->postJson("/api/bookings/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/bookings/{$id}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('detail', 'This booking is already cancelled.');
});

it('does not cancel a booking that has started', function (): void {
    actingAsUser();
    $id = book(room(), '10:00', '11:00')->json('data.id');
    $this->postJson("/api/bookings/{$id}/confirm")->assertOk();
    $this->travelTo(Booking::query()->findOrFail($id)->starts_at->addMinute());

    $this->postJson("/api/bookings/{$id}/cancel")->assertStatus(409);
});

it('hides other users\' bookings', function (): void {
    actingAsUser();
    $id = book(room(), '10:00', '11:00')->json('data.id');

    actingAsUser();
    $this->getJson("/api/bookings/{$id}")->assertNotFound()->assertJsonPath('type', '/problems/not-found');
    $this->postJson("/api/bookings/{$id}/confirm")->assertNotFound();
    $this->getJson('/api/bookings/not-a-uuid')->assertNotFound();
});

it('lists the user\'s own bookings', function (): void {
    actingAsUser();
    $room = room();
    book($room, '10:00', '11:00');
    book($room, '12:00', '13:00');
    Booking::factory()->create();

    $this->getJson('/api/bookings')->assertOk()->assertJsonCount(2, 'data');
});

it('expires holds in the background too', function (): void {
    actingAsUser();
    book(room(), '10:00', '11:00');
    $this->travel(15)->minutes();

    $this->artisan('bookings:expire-holds')->expectsOutput('1 holds expired.')->assertSuccessful();
    expect(Booking::query()->sole()->status)->toBe(BookingStatus::Expired);
});
