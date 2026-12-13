<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\Username\Api\Controllers\SuggestionsController;
use Simtabi\Laranail\Username\Api\Controllers\AvailabilityController;
use Simtabi\Laranail\Username\Api\Controllers\AccountUsernameController;

/*
 * Loaded by the provider only when `laranail.username.api.enabled` is true, under the configured
 * prefix and with the route-name prefix `laranail-username.`.
 *
 * Availability and suggestions answer a guest (a sign-up form asks before an account exists), so
 * they sit behind their own, tighter middleware. Everything under `me` is the signed-in account's.
 */
Route::middleware(config('laranail.username.api.guest_middleware'))->group(function (): void {
    Route::get('availability', AvailabilityController::class)->name('availability');
    Route::get('suggestions', SuggestionsController::class)->name('suggestions');
});

Route::middleware(config('laranail.username.api.middleware'))->group(function (): void {
    Route::get('me', [AccountUsernameController::class, 'show'])->name('show');
    Route::put('me', [AccountUsernameController::class, 'update'])->name('update');
    Route::get('me/history', [AccountUsernameController::class, 'history'])->name('history');
});
