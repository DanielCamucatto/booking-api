<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('resource_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('status', 16);
            $table->timestampTz('expires_at')->nullable()->comment('end of the hold');
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'starts_at']);
        });

        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status
            CHECK (status IN ('held', 'confirmed', 'cancelled', 'expired'))");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_interval CHECK (starts_at < ends_at)');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_hold_expires
            CHECK (status <> 'held' OR expires_at IS NOT NULL)");

        // The rule this service exists for: two active bookings of one resource never overlap.
        // Half-open ranges, so 10:00-11:00 and 11:00-12:00 do not conflict. The GiST index
        // behind the constraint also serves the overlap queries. See docs/adr/0001.
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_no_overlap
            EXCLUDE USING gist (resource_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)
            WHERE (status IN ('held', 'confirmed'))");

        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->char('request_hash', 64)->comment('SHA-256 of the request body');
            $table->foreignUuid('booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->timestampTz('created_at');
            $table->primary(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('bookings');
    }
};
