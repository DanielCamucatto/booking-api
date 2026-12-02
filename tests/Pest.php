<?php

declare(strict_types=1);

use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Feature tests run against PostgreSQL: the overlap rule is a PostgreSQL constraint.
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

function actingAsUser(?User $user = null): User
{
    $user ??= User::factory()->create();
    Sanctum::actingAs($user);

    return $user;
}

/** A resource in São Paulo, open 08:00-22:00 every day. */
function room(): Resource
{
    return Resource::factory()->open()->create();
}

/** A local time tomorrow in São Paulo, as ISO 8601 with offset. */
function tomorrowAt(string $time): string
{
    return Date::now('America/Sao_Paulo')->addDay()->format('Y-m-d')."T{$time}:00-03:00";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return TestResponse<JsonResponse>
 */
function book(Resource $resource, string $from, string $to, ?string $key = null, array $overrides = []): TestResponse
{
    /** @var TestCase $test */
    $test = test();

    return $test->postJson('/api/bookings', [
        'resource_id' => $resource->id,
        'starts_at' => tomorrowAt($from),
        'ends_at' => tomorrowAt($to),
        ...$overrides,
    ], ['Idempotency-Key' => $key ?? bin2hex(random_bytes(8))]);
}
