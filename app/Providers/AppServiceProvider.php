<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Dates never change under you: every Carbon the framework creates is immutable.
        Date::use(CarbonImmutable::class);
        // Fail on lazy loading, unknown attributes and silently discarded fills.
        Model::shouldBeStrict();
        DB::prohibitDestructiveCommands($this->app->isProduction());
    }
}
