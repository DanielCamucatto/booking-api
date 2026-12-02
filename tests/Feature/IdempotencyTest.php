<?php

declare(strict_types=1);

use App\Models\Booking;

it('replays the original booking for the same key and body', function (): void {
    actingAsUser();
    $room = room();

    $first = book($room, '10:00', '11:00', 'retry-1')->assertCreated();
    $again = book($room, '10:00', '11:00', 'retry-1')->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($again->json('data.id'))->toBe($first->json('data.id'))
        ->and(Booking::query()->count())->toBe(1);
});

it('refuses the same key with a different body', function (): void {
    actingAsUser();
    $room = room();
    book($room, '10:00', '11:00', 'retry-1')->assertCreated();

    book($room, '12:00', '13:00', 'retry-1')
        ->assertUnprocessable()
        ->assertJsonPath('type', '/problems/idempotency-key-reused');
});

it('scopes keys to the user', function (): void {
    $room = room();
    actingAsUser();
    book($room, '10:00', '11:00', 'same-key')->assertCreated();

    actingAsUser();
    book($room, '12:00', '13:00', 'same-key')->assertCreated()->assertHeader('Idempotent-Replayed', 'false');
});

it('does not keep the key when the request fails, so a retry starts over', function (): void {
    actingAsUser();
    $room = room();
    $other = Booking::factory()->for($room)->create(['starts_at' => tomorrowAt('10:00'), 'ends_at' => tomorrowAt('11:00')]);

    book($room, '10:00', '11:00', 'after-conflict')->assertStatus(409);
    $other->update(['status' => 'cancelled']);

    book($room, '10:00', '11:00', 'after-conflict')->assertCreated()->assertHeader('Idempotent-Replayed', 'false');
});
