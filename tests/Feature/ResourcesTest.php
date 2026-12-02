<?php

declare(strict_types=1);

use App\Models\Resource;
use App\Models\User;
use Illuminate\Support\Facades\Date;

it('issues a token for valid credentials only', function (): void {
    $user = User::factory()->create(['password' => 'secret-password']);

    $token = $this->postJson('/api/tokens', ['email' => $user->email, 'password' => 'secret-password', 'device_name' => 'test'])
        ->assertCreated()
        ->json('token');
    $this->getJson('/api/resources', ['Authorization' => "Bearer {$token}"])->assertOk();

    $this->postJson('/api/tokens', ['email' => $user->email, 'password' => 'wrong', 'device_name' => 'test'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
});

it('lists resources with opening hours in local time', function (): void {
    actingAsUser();
    $room = room();

    $this->getJson("/api/resources/{$room->id}")
        ->assertOk()
        ->assertJsonPath('data.timezone', 'America/Sao_Paulo')
        ->assertJsonPath('data.opening_hours.0', ['weekday' => 1, 'opens_at' => '08:00', 'closes_at' => '22:00']);
    $this->getJson('/api/resources')->assertOk()->assertJsonCount(1, 'data');
});

it('shows free intervals of a local date', function (): void {
    actingAsUser();
    $room = room();
    book($room, '10:00', '11:00');
    book($room, '11:00', '12:30');
    $date = Date::now('America/Sao_Paulo')->addDay()->format('Y-m-d');

    $this->getJson("/api/resources/{$room->id}/availability?date={$date}")
        ->assertOk()
        ->assertJsonPath('timezone', 'America/Sao_Paulo')
        ->assertJsonPath('free', [
            ['starts_at' => "{$date}T11:00:00Z", 'ends_at' => "{$date}T13:00:00Z"],
            ['starts_at' => "{$date}T15:30:00Z", 'ends_at' => Date::parse($date)->addDay()->format('Y-m-d').'T01:00:00Z'],
        ]);
});

it('handles the day clocks move forward', function (): void {
    // New York skips 02:00-03:00 on 14 March 2027: a 00:00-06:00 opening lasts five hours.
    actingAsUser();
    $this->travelTo('2027-03-01T12:00:00Z');
    $studio = Resource::factory()->open('00:00', '06:00')->create(['timezone' => 'America/New_York']);

    $this->getJson("/api/resources/{$studio->id}/availability?date=2027-03-14")
        ->assertJsonPath('free', [['starts_at' => '2027-03-14T05:00:00Z', 'ends_at' => '2027-03-14T10:00:00Z']]);

    // 01:30 EST to 03:30 EDT is one hour of real time.
    $this->postJson('/api/bookings', [
        'resource_id' => $studio->id,
        'starts_at' => '2027-03-14T01:30:00-05:00',
        'ends_at' => '2027-03-14T03:30:00-04:00',
    ], ['Idempotency-Key' => 'dst'])->assertCreated()->assertJsonPath('data.ends_at', '2027-03-14T07:30:00Z');
});

it('validates the availability date', function (): void {
    actingAsUser();
    $this->getJson('/api/resources/'.room()->id.'/availability?date=14/03/2027')->assertUnprocessable();
    $this->getJson('/api/resources/999/availability?date=2027-03-14')->assertNotFound();
});
