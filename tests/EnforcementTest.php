<?php

declare(strict_types=1);

use Simtabi\Laranail\Username\Hooks\UsernameHooks;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Support\UsernameChange;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Exceptions\UsernameChangeRefused;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
});

it('refuses a change that fails the profile and reports every violation', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    try {
        $user->changeUsername('9!');
        $this->fail('expected a refusal');
    } catch (UsernameChangeRefused $refused) {
        $codes = array_map(static fn ($violation): string => $violation->code, $refused->violations);

        expect($codes)->toContain('length_min')->toContain('invalid_characters');
    }

    expect($user->fresh()?->username)->toBe('ama');
});

it('refuses a reserved word to a holder and allows it to an admin', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    expect(fn () => $user->changeUsername('support'))->toThrow(UsernameChangeRefused::class);

    $user->changeUsername('support', UsernameOrigin::Admin);

    expect($user->fresh()?->username)->toBe('support');
});

it('refuses a handle a live account holds, for every origin, whatever the case', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'Kofi']);
    $user = User::create(['email' => 'b@example.com', 'username' => 'ama']);

    foreach ([UsernameOrigin::Chosen, UsernameOrigin::Generated, UsernameOrigin::Admin] as $origin) {
        try {
            $user->changeUsername('kofi', $origin);
            $this->fail('expected a refusal');
        } catch (UsernameChangeRefused $refused) {
            expect($refused->taken)->toBeTrue();
        }
    }
});

it('does not refuse the holder choosing their own handle again in another case', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('AMA');

    expect($user->fresh()?->username)->toBe('AMA');
});

it('runs a before hook that can veto, and writes nothing when it does', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $hooks = app(UsernameHooks::class);
    $hooks->beforeChange(fn (UsernameChange $change): bool => $change->to !== 'kofi');

    expect(fn () => $user->changeUsername('kofi'))->toThrow(UsernameChangeRefused::class);
    expect($user->fresh()?->username)->toBe('ama');

    $user->changeUsername('esi');
    expect($user->fresh()?->username)->toBe('esi');
});

it('lets a before hook refuse by throwing', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    app(UsernameHooks::class)->beforeChange(function (UsernameChange $change): void {
        throw UsernameChangeRefused::vetoed($change->to);
    });

    expect(fn () => $user->changeUsername('kofi'))->toThrow(UsernameChangeRefused::class);
});

it('runs the after hook once, with both handles and the origin, after the write', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $seen = new ArrayObject;
    app(UsernameHooks::class)->afterChange(function (UsernameChange $change) use ($seen, $user): void {
        $seen->append([$change->from, $change->to, $change->origin, $user->fresh()?->username]);
    });

    $user->changeUsername('kofi', UsernameOrigin::Admin);

    expect($seen->getArrayCopy())->toBe([['ama', 'kofi', UsernameOrigin::Admin, 'kofi']]);
});

it('does not run the after hook for a refused change', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $ran = false;
    app(UsernameHooks::class)->afterChange(function () use (&$ran): void {
        $ran = true;
    });

    expect(fn () => $user->changeUsername('x'))->toThrow(UsernameChangeRefused::class);
    expect($ran)->toBeFalse();
});
