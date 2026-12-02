<?php

declare(strict_types=1);

arch()->preset()->php();
arch()->preset()->security()->ignoring('App\Http\Requests\StoreBookingRequest'); // hash() of a fingerprint, not a password

arch('strict types everywhere')->expect('App')->toUseStrictTypes();

arch('domain code does not depend on HTTP')
    ->expect('App\Booking')
    ->not->toUse(['Illuminate\Http', 'App\Http']);

arch('controllers do not query the database directly')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('business errors are booking exceptions')
    ->expect('App\Booking\Exceptions')
    ->toExtend('App\Booking\Exceptions\BookingException')
    ->ignoring('App\Booking\Exceptions\BookingException');
