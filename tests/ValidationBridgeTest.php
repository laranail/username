<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Simtabi\Laranail\Validation\FluentRule;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\Validation\Builder\Nodes\UsernameRule;

/**
 * The one-way bridge, proven end to end: with laranail/validation installed, its username() builder
 * node carries ->notReserved() and ->changeable(). The validator never knows this package exists,
 * and every other test in this suite passes with the validator absent.
 */
beforeEach(function (): void {
    if (! class_exists(UsernameRule::class)) {
        $this->markTestSkipped('laranail/validation not installed');
    }

    config()->set('laranail.username-history.reserve_days', 30);
});

it('teaches username() both macros', function (): void {
    expect(UsernameRule::hasMacro('notReserved'))->toBeTrue()
        ->and(UsernameRule::hasMacro('changeable'))->toBeTrue();
});

it('refuses a released handle through the fluent chain, end to end', function (): void {
    $releaser = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $releaser->update(['username' => 'kofi']);

    $rules = ['username' => [FluentRule::username()->required()->notReserved()]];

    expect(Validator::make(['username' => 'ama'], $rules)->passes())->toBeFalse()
        ->and(Validator::make(['username' => 'fresh_name'], $rules)->passes())->toBeTrue();

    // The releaser may take their own handle back.
    $own = ['username' => [FluentRule::username()->required()->notReserved($releaser)]];

    expect(Validator::make(['username' => 'ama'], $own)->passes())->toBeTrue();
});

it('enforces the cooldown through the fluent chain', function (): void {
    config()->set('laranail.username-history.change_every_days', 7);
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $rules = ['username' => [FluentRule::username()->required()->changeable($user)]];

    expect(Validator::make(['username' => 'kofi_two'], $rules)->passes())->toBeFalse();

    $this->travel(8)->days();

    expect(Validator::make(['username' => 'kofi_two'], $rules)->passes())->toBeTrue();
});
