<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Http\Middleware\RequireUsernameChange;

beforeEach(function (): void {
    Route::middleware([RequireUsernameChange::class])->group(function (): void {
        Route::get('/dashboard', fn () => 'dashboard')->name('dashboard');
        Route::get('/account/username', fn () => 'form')->name('account.username');
        Route::post('/account/username', fn () => 'saved')->name('account.username.update');
    });

    // Routes added after boot are not in the name lookup until it is rebuilt.
    Route::getRoutes()->refreshNameLookups();
});

function flagged(): User
{
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->requireUsernameChange('reserved word');

    return $user;
}

it('lets a guest and an unflagged account through', function (): void {
    $this->get('/dashboard')->assertOk();

    $this->actingAs(User::create(['email' => 'a@example.com', 'username' => 'ama']))
        ->get('/dashboard')->assertOk();
});

it('holds a flagged account with 428 when no form is configured', function (): void {
    $this->actingAs(flagged())->get('/dashboard')->assertStatus(428);
    $this->actingAs(flagged())->getJson('/dashboard')->assertStatus(428);
});

it('sends a browser to the configured form, and lets the form and its submission through', function (): void {
    config()->set('laranail.username-history.change_required.redirect_route', 'account.username');
    $user = flagged();

    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('account.username'));
    $this->actingAs($user)->get('/account/username')->assertOk();
    $this->actingAs($user)->post('/account/username')->assertOk();
});

it('still answers a JSON client with 428 rather than a redirect', function (): void {
    config()->set('laranail.username-history.change_required.redirect_route', 'account.username');

    $this->actingAs(flagged())->getJson('/dashboard')->assertStatus(428);
});

it('releases the account once the change is made', function (): void {
    $user = flagged();
    $user->changeUsername('kofi');

    $this->actingAs($user)->get('/dashboard')->assertOk();
});
