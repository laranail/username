<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Support\UsernameOrigin;
use Simtabi\Laranail\UsernameHistory\Rules\UsernameChangeAllowed;
use Simtabi\Laranail\UsernameHistory\Exceptions\UsernameChangeRefused;

beforeEach(function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
    config()->set('laranail.username-history.change_every_days', 7);
});

it('allows a change at any time when no cooldown is configured', function (): void {
    config()->set('laranail.username-history.change_every_days', 0);
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('kofi');
    $user->changeUsername('esi');

    expect($user->fresh()?->username)->toBe('esi');
});

it('refuses a second chosen change inside the cooldown and says when it may happen', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    try {
        $user->changeUsername('kofi');
        $this->fail('expected a refusal');
    } catch (UsernameChangeRefused $refused) {
        expect($refused->allowedAt?->isSameDay(now()->addDays(7)))->toBeTrue()
            ->and($refused->reservedUsername)->toBeNull();
    }

    expect($user->fresh()?->username)->toBe('ama')
        ->and($user->usernameChangeAllowedAt())->not->toBeNull();

    $this->travel(8)->days();

    $user->changeUsername('kofi');

    expect($user->fresh()?->username)->toBe('kofi');
});

it('starts no cooldown from a handle the system generated', function (): void {
    $user = new User(['email' => 'a@example.com', 'username' => 'user8841'])
        ->withUsernameOrigin(UsernameOrigin::Generated);
    $user->save();

    // Picking a real handle straight after signup must not be refused.
    $user->changeUsername('ama');

    expect($user->fresh()?->username)->toBe('ama')
        ->and($user->usernameSnapshot()->coolingDown())->toBeTrue();
});

it('lets an administrator rename inside the cooldown, and does not start one for the holder', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('kofi', UsernameOrigin::Admin);

    expect($user->fresh()?->username)->toBe('kofi')
        ->and($user->usernameSnapshot()->coolingDown())->toBeFalse();

    // The holder is free to choose their own, because nobody but an administrator chose 'kofi'.
    $user->changeUsername('esi');

    expect($user->fresh()?->username)->toBe('esi');
});

it('does not count a change of case as a change', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('AMA');

    expect($user->fresh()?->username)->toBe('AMA')
        ->and($user->previousUsernames())->toBe([]);
});

it('reports the cooldown through the rule, beside the field', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $check = static fn (string $value): bool => Validator::make(
        ['username' => $value],
        ['username' => [new UsernameChangeAllowed($user)]],
    )->passes();

    expect($check('kofi'))->toBeFalse()
        // The form re-submitted unchanged is not a change.
        ->and($check('ama'))->toBeTrue()
        ->and($check('AMA'))->toBeTrue();

    $this->travel(8)->days();

    expect($check('kofi'))->toBeTrue();
});

it('puts the date into the cooldown message', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $validator = Validator::make(['username' => 'kofi'], ['username' => [new UsernameChangeAllowed($user)]]);
    $validator->passes();

    expect($validator->errors()->first('username'))->toContain('can be changed again')->not->toContain(':date');
});
