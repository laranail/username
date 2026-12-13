<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Events\UsernameChanged;
use Simtabi\Laranail\Username\Support\UsernameOrigin;

it('leaves a blank username blank by default', function (): void {
    $user = User::create(['email' => 'a@example.com', 'name' => 'Ada Lovelace']);

    expect($user->fresh()?->username)->toBeNull();
});

it('generates a username on create when configured, from the name, marked as generated', function (): void {
    config()->set('laranail.username.generation.on_create', true);

    $user = User::create(['email' => 'a@example.com', 'name' => 'Ada Lovelace']);

    expect($user->fresh()?->username)->toBe('ada.lovelace')
        ->and($user->usernameSnapshot()->origin)->toBe(UsernameOrigin::Generated)
        ->and($user->hasChosenUsername())->toBeFalse();
});

it('falls back to the email when there is no name', function (): void {
    config()->set('laranail.username.generation.on_create', true);

    $user = User::create(['email' => 'kofi.mensah@example.com']);

    expect($user->fresh()?->username)->toBe('kofi.mensah');
});

it('keeps a username the caller supplied', function (): void {
    config()->set('laranail.username.generation.on_create', true);

    $user = User::create(['email' => 'a@example.com', 'name' => 'Ada Lovelace', 'username' => 'ada_l']);

    expect($user->fresh()?->username)->toBe('ada_l')
        ->and($user->hasChosenUsername())->toBeTrue();
});

it('gives two accounts with the same name two different handles', function (): void {
    config()->set('laranail.username.generation.on_create', true);

    $one = User::create(['email' => 'a@example.com', 'name' => 'Ada Lovelace']);
    $two = User::create(['email' => 'b@example.com', 'name' => 'Ada Lovelace']);

    expect($one->fresh()?->username)->not->toBe($two->fresh()?->username);
});

it('lets a generated handle start the cooldown only once the holder chooses one', function (): void {
    config()->set('laranail.username.generation.on_create', true);
    config()->set('laranail.username.change_every_days', 7);

    $user = User::create(['email' => 'a@example.com', 'name' => 'Ada Lovelace']);

    expect($user->usernameChangeAllowedAt())->toBeNull();

    $user->changeUsername('ada_l');

    expect($user->usernameChangeAllowedAt())->not->toBeNull();
});

it('fires the change event only for a change, not for the first username', function (): void {
    Event::fake([UsernameChanged::class]);
    config()->set('laranail.username.generation.on_create', true);

    $user = User::create(['email' => 'a@example.com', 'name' => 'Ada Lovelace']);
    Event::assertNotDispatched(UsernameChanged::class);

    $user->changeUsername('ada_l');
    Event::assertDispatched(UsernameChanged::class);
});
