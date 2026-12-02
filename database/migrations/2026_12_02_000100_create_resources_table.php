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
        Schema::create('resources', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('timezone')->comment('IANA zone; opening hours are local to it');
            $table->unsignedSmallInteger('slot_minutes')->default(30)->comment('bookings start on this grid, local time');
            $table->unsignedSmallInteger('min_minutes')->default(30);
            $table->unsignedSmallInteger('max_minutes')->default(240);
            $table->timestamps();
        });

        Schema::create('opening_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('resource_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday')->comment('ISO 8601: 1 = Monday … 7 = Sunday');
            $table->time('opens_at');
            $table->time('closes_at');
            $table->unique(['resource_id', 'weekday', 'opens_at']);
        });

        DB::statement('ALTER TABLE opening_hours ADD CONSTRAINT opening_hours_weekday CHECK (weekday BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE opening_hours ADD CONSTRAINT opening_hours_order CHECK (opens_at < closes_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_hours');
        Schema::dropIfExists('resources');
    }
};
