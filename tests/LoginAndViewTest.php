<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Contracts\Hashing\Hasher;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Auth\LoginByUsername;
use Simtabi\Laranail\Username\Tests\Fixtures\CountingHasher;

it('signs in by the current username or the email, and by nothing else', function (): void {
    $password = bin2hex(random_bytes(8));
    $user = User::create(['email' => 'ama@example.com', 'username' => 'Ama', 'password' => app(Hasher::class)->make($password)]);
    $user->update(['username' => 'kofi']);
    $login = app(LoginByUsername::class);

    expect($login->attempt(User::class, 'KOFI', $password)?->is($user))->toBeTrue()
        ->and($login->attempt(User::class, 'ama@example.com', $password)?->is($user))->toBeTrue()
        // The released handle is no way in.
        ->and($login->attempt(User::class, 'ama', $password))->toBeNull()
        ->and($login->attempt(User::class, 'kofi', 'not the password'))->toBeNull()
        ->and($login->attempt(User::class, 'nobody', $password))->toBeNull()
        ->and($login->attempt(User::class, '', $password))->toBeNull()
        ->and($login->attempt(User::class, 'kofi', null))->toBeNull()
        // Email can be switched off.
        ->and($login->attempt(User::class, 'ama@example.com', $password, allowEmail: false))->toBeNull();
});

it('does the same work for an account that does not exist', function (): void {
    $hasher = new CountingHasher(app(Hasher::class));
    $login = new LoginByUsername($hasher);

    $login->attempt(User::class, 'nobody', 'whatever');

    // One comparison, plus one hash made for the decoy.
    expect($hasher->checks)->toBe(1);
});

it('returns a closure that reads the request fields', function (): void {
    $password = bin2hex(random_bytes(8));
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama', 'password' => app(Hasher::class)->make($password)]);

    $attempt = app(LoginByUsername::class)->for(User::class, field: 'login');

    expect($attempt(Illuminate\Http\Request::create('/login', 'POST', ['login' => 'ama', 'password' => $password]))?->is($user))->toBeTrue()
        ->and($attempt(Illuminate\Http\Request::create('/login', 'POST', ['username' => 'ama', 'password' => $password])))->toBeNull();
});

it('renders the availability input under the vendor-scoped names', function (): void {
    // The endpoint is written into the script as JSON, which escapes the slashes.
    $html = str_replace('\\/', '/', Blade::render('<x-laranail-username::availability name="handle" label="Pick one" :debounce="250" />'));

    expect($html)->toContain('name="handle"')
        ->toContain('Pick one')
        ->toContain('/api/username/availability')
        ->toContain('data-laranail-username-status')
        ->toContain('aria-live="polite"');
});

it('renders a plain input, with no script, when there is no endpoint', function (): void {
    $html = Blade::render('<x-laranail-username::availability name="handle" url="" />');

    expect($html)->toContain('name="handle"')->not->toContain('<script>');
});

it('points at a given endpoint instead of the shipped route', function (): void {
    expect(str_replace('\\/', '/', Blade::render('<x-laranail-username::availability url="/check-handle" />')))->toContain('/check-handle');
});

it('cannot be broken out of its script by an endpoint that contains a closing tag', function (): void {
    $html = Blade::render('<x-laranail-username::availability url="/x</script><b>y" />');

    expect($html)->not->toContain('/x</script><b>')->toContain('\u003C\/script\u003E');
});
