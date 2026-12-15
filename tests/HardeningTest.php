<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Builder\ReservedNames;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
});

/** @return list<string> */
function violationCodes(string $username): array
{
    return array_map(static fn ($violation): string => $violation->code, app(UsernameManager::class)->check($username)->violations);
}

it('limits an address, whatever it asks, and another address has its own budget', function (): void {
    config()->set('laranail.username.api.limits', ['per_ip' => 2, 'per_account' => 60, 'global' => null]);

    $ask = fn (string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])->getJson('/api/username/availability?username=' . bin2hex(random_bytes(4)));

    $ask('10.0.0.1')->assertOk();
    $ask('10.0.0.1')->assertOk();
    $ask('10.0.0.1')->assertStatus(429);

    // Control: the limit is the address's, not a global switch.
    $ask('10.0.0.2')->assertOk();
});

it('limits everyone together when a total is set, however many addresses ask', function (): void {
    config()->set('laranail.username.api.limits', ['per_ip' => 100, 'per_account' => 100, 'global' => 3]);

    foreach (['10.0.1.1', '10.0.1.2', '10.0.1.3'] as $ip) {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->getJson('/api/username/availability?username=aaa')->assertOk();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.4'])->getJson('/api/username/availability?username=aaa')->assertStatus(429);
});

it('ships the registered limiter as the guest throttle', function (): void {
    expect(config('laranail.username.api.guest_middleware'))->toBe(['api', 'throttle:laranail-username'])
        ->and(app('router')->getRoutes()->getByName('laranail-username.availability')?->gatherMiddleware())->toContain('throttle:laranail-username');
});

it('pads an answer to the configured floor and leaves the body alone', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'taken']);
    config()->set('laranail.username.api.min_response_ms', 120);

    $started = hrtime(true);
    $taken = $this->getJson('/api/username/availability?username=taken');
    $elapsed = (hrtime(true) - $started) / 1_000_000;

    $started = hrtime(true);
    $free = $this->getJson('/api/username/availability?username=nobody-has-this');
    $freeElapsed = (hrtime(true) - $started) / 1_000_000;

    expect($elapsed)->toBeGreaterThanOrEqual(115)->and($freeElapsed)->toBeGreaterThanOrEqual(115);
    expect($taken->json('data.available'))->toBeFalse()->and($free->json('data.available'))->toBeTrue();
});

it('offers alternatives with the refusal when asked, and none otherwise', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'kofi.mensah']);

    $with = $this->getJson('/api/username/availability?username=kofi.mensah&suggest=3')->assertOk();

    expect($with->json('data.available'))->toBeFalse()
        ->and($with->json('data.suggestions'))->toBeArray()->not->toBeEmpty()->toHaveCount(3);

    $suggestions = (array) $with->json('data.suggestions');
    expect($suggestions)->not->toContain('kofi.mensah');

    foreach ($suggestions as $suggestion) {
        $suggestion = strval($suggestion);
        expect(app(UsernameManager::class)->check($suggestion)->passes())->toBeTrue();
    }

    expect($this->getJson('/api/username/availability?username=kofi.mensah')->json('data'))->not->toHaveKey('suggestions');
    expect($this->getJson('/api/username/availability?username=somebody.else&suggest=3')->json('data.suggestions'))->toBe([]);
    $this->getJson('/api/username/availability?username=x&suggest=9')->assertStatus(422);
});

it('reserves the first segment of every route the application registers', function (): void {
    Route::get('/pricing/{plan}', fn (): string => 'x');
    Route::get('/{wildcard}/edit', fn (): string => 'x');

    expect(violationCodes('pricing'))->toContain('reserved_word')
        // The package's own prefix is reserved by the same rule, which is the non-vacuity control.
        ->and(violationCodes('api'))->toContain('reserved_word')
        // A parameter has no fixed name, and a handle no route claims stays free.
        ->and(violationCodes('wildcard'))->toBe([])
        ->and(violationCodes('unclaimed'))->toBe([]);
});

it('lets a route segment be released from the reserve, or the whole behaviour switched off', function (): void {
    config()->set('laranail.username.reserved.routes_except', ['pricing']);
    Route::get('/pricing', fn (): string => 'x');
    Route::get('/billing-portal', fn (): string => 'x');

    expect(violationCodes('pricing'))->toBe([])
        ->and(violationCodes('billing-portal'))->toContain('reserved_word');
});

it('reserves no route segment when the setting is off', function (): void {
    config()->set('laranail.username.reserved.routes', false);
    Route::get('/pricing', fn (): string => 'x');

    expect(violationCodes('pricing'))->toBe([])
        ->and(app(ReservedNames::class)->names())->not->toContain('pricing');
});

it('asks nothing more of a guest by default', function (): void {
    expect(config('laranail.username.api.guest_rules'))->toBe([]);

    $this->getJson('/api/username/availability?username=' . bin2hex(random_bytes(4)))->assertOk();
});

it('runs the configured guest rules on both guest routes, and refuses a request that omits the field', function (): void {
    config()->set('laranail.username.api.guest_rules', ['challenge' => ['required', 'in:solved']]);

    $handle = bin2hex(random_bytes(4));

    $this->getJson('/api/username/availability?username=' . $handle)->assertStatus(422)->assertJsonValidationErrors('challenge');
    $this->getJson('/api/username/availability?username=' . $handle . '&challenge=wrong')->assertStatus(422);
    $this->getJson('/api/username/suggestions?name=Esi+Mensah')->assertStatus(422)->assertJsonValidationErrors('challenge');

    // Controls: the same requests pass once the challenge is answered, so the rule is what refused them.
    $this->getJson('/api/username/availability?username=' . $handle . '&challenge=solved')->assertOk();
    $this->getJson('/api/username/suggestions?name=Esi+Mensah&challenge=solved')->assertOk();
});

it('does not let config replace a built-in guest field', function (): void {
    config()->set('laranail.username.api.guest_rules', ['username' => ['nullable'], 'count' => ['prohibited']]);

    $this->getJson('/api/username/availability')->assertStatus(422)->assertJsonValidationErrors('username');
    $this->getJson('/api/username/suggestions?name=Esi&count=3')->assertOk();
});

it('leaves the account routes out of the guest rules', function (): void {
    config()->set('laranail.username.api.guest_rules', ['challenge' => ['required']]);

    $this->actingAs(User::create(['name' => 'Esi', 'email' => bin2hex(random_bytes(4)) . '@example.test', 'password' => bin2hex(random_bytes(8))]))
        ->getJson('/api/username/me')->assertOk();
});
