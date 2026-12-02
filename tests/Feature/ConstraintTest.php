<?php

declare(strict_types=1);

use App\Models\Resource;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// The rule holds even for writes that bypass the application.

function insertBooking(int $resource, int $user, string $from, string $to, string $status = 'confirmed'): void
{
    DB::table('bookings')->insert([
        'id' => (string) Str::uuid7(),
        'resource_id' => $resource,
        'user_id' => $user,
        'starts_at' => $from,
        'ends_at' => $to,
        'status' => $status,
        'expires_at' => $status === 'held' ? '2030-01-01T00:00:00Z' : null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

beforeEach(function (): void {
    $this->resource = Resource::factory()->create()->id;
    $this->user = User::factory()->create()->id;
    insertBooking($this->resource, $this->user, '2030-01-01T10:00:00Z', '2030-01-01T11:00:00Z');
});

it('rejects an overlapping row with an exclusion violation', function (): void {
    expect(fn () => insertBooking($this->resource, $this->user, '2030-01-01T10:59:00Z', '2030-01-01T12:00:00Z', 'held'))
        ->toThrow(fn (QueryException $e) => expect($e->getCode())->toBe('23P01'));
});

it('accepts touching intervals and inactive rows', function (): void {
    insertBooking($this->resource, $this->user, '2030-01-01T11:00:00Z', '2030-01-01T12:00:00Z');
    insertBooking($this->resource, $this->user, '2030-01-01T10:00:00Z', '2030-01-01T11:00:00Z', 'cancelled');
    insertBooking($this->resource, $this->user, '2030-01-01T10:00:00Z', '2030-01-01T11:00:00Z', 'expired');

    expect(DB::table('bookings')->count())->toBe(4);
});

it('rejects empty intervals and unknown statuses', function (string $from, string $to, string $status): void {
    expect(fn () => insertBooking($this->resource, $this->user, $from, $to, $status))->toThrow(QueryException::class);
})->with([
    ['2030-01-02T10:00:00Z', '2030-01-02T10:00:00Z', 'confirmed'],
    ['2030-01-02T10:00:00Z', '2030-01-02T11:00:00Z', 'pending'],
]);
