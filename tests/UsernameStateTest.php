<?php

declare(strict_types=1);

use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Models\UsernameState;
use Simtabi\Laranail\UsernameHistory\Support\UsernameSnapshot;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameStateStore;

it('answers an empty snapshot for an account nobody recorded, never null', function (): void {
    $user = User::create(['email' => 'a@example.com']);

    $snapshot = $user->usernameSnapshot();

    expect($snapshot)->toBeInstanceOf(UsernameSnapshot::class)
        ->and($snapshot->known())->toBeFalse()
        ->and($snapshot->chosen())->toBeFalse()
        ->and($snapshot->changeRequired())->toBeFalse()
        ->and($user->hasChosenUsername())->toBeFalse()
        ->and($user->usernameChangeRequired())->toBeFalse();
});

it('flags an account that has no state row yet, once, and says why', function (): void {
    $user = User::create(['email' => 'a@example.com']);

    expect($user->requireUsernameChange('impersonation report'))->toBeTrue()
        ->and($user->requireUsernameChange('again'))->toBeFalse()
        ->and($user->usernameChangeRequired())->toBeTrue()
        ->and($user->usernameSnapshot()->changeRequiredReason)->toBe('impersonation report')
        ->and(UsernameState::query()->count())->toBe(1);
});

it('clears the flag when the username changes, and when it is cleared by hand', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->requireUsernameChange('reserved word');
    expect($user->usernameChangeRequired())->toBeTrue();

    $user->update(['username' => 'kofi']);
    expect($user->usernameChangeRequired())->toBeFalse();

    $user->requireUsernameChange('again');
    $user->clearUsernameChangeRequirement();

    expect($user->usernameChangeRequired())->toBeFalse()
        ->and($user->usernameSnapshot()->changeRequiredReason)->toBeNull();
});

it('keeps exactly one state row per account however often it changes', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'a1']);

    foreach (['a2', 'a3', 'a4'] as $next) {
        $user->update(['username' => $next]);
    }

    $user->requireUsernameChange('x');

    expect(UsernameState::query()->count())->toBe(1);
});

it('holds no username in the state row', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    expect(array_keys($user->usernameState()->firstOrFail()->getAttributes()))
        ->not->toContain('username');
});

it('resolves the state contract to the same object as the archive contract by default', function (): void {
    expect(app(UsernameStateStore::class))->toBe(app(Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore::class));
});
