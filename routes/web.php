<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => ['name' => 'booking-api', 'docs' => 'https://github.com/DanielCamucatto/booking-api#api']);
