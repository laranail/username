<?php

declare(strict_types=1);

use Laravel\Fortify\Fortify;
use Illuminate\Contracts\Hashing\Hasher;
use Laravel\Fortify\FortifyServiceProvider;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Auth\LoginByUsername;

// These tests drive Fortify itself: its provider, its real POST /login route and its own
// authentication pipeline. The callback is installed exactly as docs/recipes/login-by-username.md
// shows, so a change in how Fortify calls it fails here rather than in a host application.

beforeEach(function (): void {
    config([
        // The web group encrypts cookies. Older Testbench releases set no key, so generate one per run.
        'app.key'          => 'base64:' . base64_encode(random_bytes(32)),
        'fortify.views'    => false,
        'fortify.guard'    => 'web',
        'fortify.username' => 'login',
        'fortify.home'     => '/home',
        'fortify.features' => [],
    ]);

    app()->register(FortifyServiceProvider::class);
    app('router')->getRoutes()->refreshNameLookups();

    Fortify::authenticateUsing(app(LoginByUsername::class)->for(User::class, field: 'login'));
});

afterEach(function (): void {
    Fortify::$authenticateUsingCallback = null;
});

function holder(string $handle, string $password): User
{
    return User::create(['email' => $handle . '@example.com', 'username' => $handle, 'password' => app(Hasher::class)->make($password)]);
}

it('serves the real Fortify login route, so the tests below drive Fortify and not a stand-in', function (): void {
    $login = collect(app('router')->getRoutes()->getRoutes())->first(fn ($route) => $route->uri() === 'login' && in_array('POST', $route->methods(), true));

    expect($login)->not->toBeNull()
        ->and($login->getActionName())->toContain('Laravel\\Fortify');
});

it('signs in through Fortify by the current username, in any case', function (): void {
    $password = bin2hex(random_bytes(8));
    $user = holder('ama', $password);
    $user->update(['username' => 'kofi']);

    $this->post('/login', ['login' => 'KOFI', 'password' => $password])->assertRedirect('/home');

    $this->assertAuthenticatedAs($user->fresh());
});

it('signs in through Fortify by the email address', function (): void {
    $password = bin2hex(random_bytes(8));
    $user = holder('ama', $password);

    $this->post('/login', ['login' => 'ama@example.com', 'password' => $password])->assertRedirect('/home');

    $this->assertAuthenticatedAs($user);
});

it('refuses a released handle through Fortify, which is the takeover the reserve window exists to stop', function (): void {
    $password = bin2hex(random_bytes(8));
    $user = holder('ama', $password);
    $user->update(['username' => 'kofi']);

    $this->post('/login', ['login' => 'ama', 'password' => $password])->assertSessionHasErrors('login');

    $this->assertGuest();
});

it('refuses a wrong password and an unknown account with the same Fortify error', function (): void {
    $password = bin2hex(random_bytes(8));
    holder('ama', $password);

    $this->post('/login', ['login' => 'ama', 'password' => 'not the password'])->assertSessionHasErrors('login');
    $wrongMessage = session('errors')->get('login');

    $this->flushSession();

    $this->post('/login', ['login' => 'nobody', 'password' => $password])->assertSessionHasErrors('login');

    $this->assertGuest();
    expect($wrongMessage)->not->toBeEmpty()
        ->and(session('errors')->get('login'))->toBe($wrongMessage);
});
