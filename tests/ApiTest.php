<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\Username\Tests\Fixtures\User;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
});

it('registers every route under the vendor-scoped name and the configured prefix', function (): void {
    $names = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route): ?string => $route->getName())
        ->filter(fn (?string $name): bool => $name !== null && str_starts_with($name, 'laranail-username.'))
        ->values()
        ->all();

    expect($names)->toEqualCanonicalizing([
        'laranail-username.availability',
        'laranail-username.suggestions',
        'laranail-username.show',
        'laranail-username.update',
        'laranail-username.history',
    ])->and(route('laranail-username.show', absolute: false))->toBe('/api/username/me');
});

it('says a free handle is available and normalises it', function (): void {
    $this->getJson('/api/username/availability?username=Kofi.Mensah')
        ->assertOk()
        ->assertJsonPath('data.username', 'kofi.mensah')
        ->assertJsonPath('data.available', true)
        ->assertJsonPath('data.violations', []);
});

it('says unavailable for a taken handle and for a reserved one, in the same words', function (): void {
    $other = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $other->changeUsername('esi');

    $taken = $this->getJson('/api/username/availability?username=esi')->assertOk()->json('data');
    $reserved = $this->getJson('/api/username/availability?username=ama')->assertOk()->json('data');

    expect($taken['available'])->toBeFalse()
        ->and($reserved['available'])->toBeFalse()
        ->and($taken['violations'])->toBe($reserved['violations'])
        ->and(array_keys($taken))->toBe(array_keys($reserved));
});

it('lists policy violations with a code and a message, naming no configured term', function (): void {
    $response = $this->getJson('/api/username/availability?username=admin')->assertOk();

    expect($response->json('data.available'))->toBeFalse()
        ->and($response->json('data.violations.0.code'))->toBe('reserved_word')
        ->and($response->json('data.violations.0.message'))->not->toContain('admin');
});

it('requires a username to check', function (): void {
    $this->getJson('/api/username/availability')->assertUnprocessable()->assertJsonValidationErrors('username');
});

it('suggests free handles from a name and honours the count', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'ada.lovelace']);

    $suggestions = $this->getJson('/api/username/suggestions?name=Ada%20Lovelace&count=3')->assertOk()->json('data.suggestions');

    expect($suggestions)->toHaveCount(3)->and($suggestions)->not->toContain('ada.lovelace');
});

it('caps the suggestion count', function (): void {
    $this->getJson('/api/username/suggestions?name=Ada&count=50')->assertUnprocessable();
});

it('keeps the account routes behind authentication', function (): void {
    $this->getJson('/api/username/me')->assertUnauthorized();
    $this->putJson('/api/username/me', ['username' => 'kofi'])->assertUnauthorized();
    $this->getJson('/api/username/me/history')->assertUnauthorized();
});

it('shows the signed-in account its own username and facts', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $this->actingAs($user)->getJson('/api/username/me')
        ->assertOk()
        ->assertJsonPath('data.username', 'ama')
        ->assertJsonPath('data.origin', 'chosen')
        ->assertJsonPath('data.change_required', false);
});

it('changes the username, and the history lists the one it released', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $this->actingAs($user)->putJson('/api/username/me', ['username' => 'Kofi'])
        ->assertOk()
        ->assertJsonPath('data.username', 'Kofi');

    $this->actingAs($user)->getJson('/api/username/me/history')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.username', 'ama');
});

it('answers 422 for a handle that fails the profile, is taken, or is reserved', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    User::create(['email' => 'b@example.com', 'username' => 'kofi']);
    $other = User::create(['email' => 'c@example.com', 'username' => 'esi']);
    $other->changeUsername('esi.m');

    foreach (['x', 'support', 'kofi', 'esi'] as $candidate) {
        $this->actingAs($user)->putJson('/api/username/me', ['username' => $candidate])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');
    }

    expect($user->fresh()?->username)->toBe('ama');
});

it('answers 422 with the date when the cooldown has not passed', function (): void {
    config()->set('laranail.username.change_every_days', 7);
    // The username given at creation was chosen, so the window is already open.
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $response = $this->actingAs($user)->putJson('/api/username/me', ['username' => 'esi'])->assertUnprocessable();

    expect($response->json('errors.username.0'))->toContain(now()->addDays(7)->format('Y-m-d'));
});

it('never lets the history endpoint show another account', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $other = User::create(['email' => 'b@example.com', 'username' => 'kofi']);
    $other->changeUsername('esi');

    $this->actingAs($user)->getJson('/api/username/me/history')->assertOk()->assertJsonCount(0, 'data');
});

it('refuses an account that does not implement the holder contract', function (): void {
    $member = new Illuminate\Foundation\Auth\User;
    $member->forceFill(['id' => 1]);

    $this->actingAs($member)->getJson('/api/username/me')->assertForbidden();
});
