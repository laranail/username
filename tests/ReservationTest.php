<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Validator;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Support\UsernameOrigin;
use Simtabi\Laranail\UsernameHistory\Rules\UsernameNotReserved;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\ThrowingStore;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\UsernameHistory\Exceptions\UsernameChangeRefused;

/** An account that released `ama` just now. */
function releaser(): User
{
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);

    return $user;
}

function passes(string $value, ?User $as = null): bool
{
    return Validator::make(['username' => $value], ['username' => [new UsernameNotReserved($as)]])->passes();
}

it('refuses a registration for a handle released inside the window', function (): void {
    releaser();

    expect(passes('ama'))->toBeFalse()
        ->and(passes('AMA'))->toBeFalse()
        ->and(passes(' ama '))->toBeFalse()
        ->and(passes('somebody-else'))->toBeTrue();
});

it('refuses another account too, and lets the releaser take their own handle back', function (): void {
    $releaser = releaser();
    $other = User::create(['email' => 'b@example.com', 'username' => 'zed']);

    expect(passes('ama', $other))->toBeFalse()
        ->and(passes('ama', $releaser))->toBeTrue();
});

it('releases the handle once the window has passed', function (): void {
    config()->set('laranail.username-history.reserve_days', 30);
    releaser();

    $this->travel(29)->days();
    expect(passes('ama'))->toBeFalse();

    $this->travel(2)->days();
    expect(passes('ama'))->toBeTrue();
});

it('reserves nothing when the window is zero', function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
    releaser();

    expect(passes('ama'))->toBeTrue();
});

it('never says which account released the handle', function (): void {
    releaser();

    $validator = Validator::make(['username' => 'ama'], ['username' => [new UsernameNotReserved]]);

    expect($validator->passes())->toBeFalse()
        ->and(implode(' ', $validator->errors()->all()))->not->toContain('kofi')
        ->and($validator->errors()->all())->toHaveCount(1);
});

it('keeps the window apart per tenant', function (): void {
    config()->set('laranail.username-history.tenancy.resolver', Simtabi\Laranail\UsernameHistory\Tenancy\UserColumnTenantResolver::class);
    app()->forgetInstance(Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver::class);
    app()->forgetInstance(UsernameHistoryStore::class);

    $acme = User::create(['email' => 'a@example.com', 'username' => 'ama', 'tenant_id' => 'acme']);
    $acme->update(['username' => 'kofi']);

    $sameTenant = User::create(['email' => 'b@example.com', 'username' => 'x1', 'tenant_id' => 'acme']);
    $otherTenant = User::create(['email' => 'c@example.com', 'username' => 'x2', 'tenant_id' => 'globex']);

    expect(passes('ama', $sameTenant))->toBeFalse()
        ->and(passes('ama', $otherTenant))->toBeTrue();
});

it('fails closed when the store errors, unless told to degrade', function (): void {
    app()->instance(UsernameHistoryStore::class, new ThrowingStore);

    expect(passes('ama'))->toBeFalse();

    config()->set('laranail.username-history.on_store_error', 'degrade');

    expect(passes('ama'))->toBeTrue();
});

it('refuses a reserved handle through changeUsername, and lets an administrator through', function (): void {
    releaser();
    $other = User::create(['email' => 'b@example.com', 'username' => 'zed']);

    expect(static fn () => $other->changeUsername('ama'))->toThrow(UsernameChangeRefused::class);
    expect($other->fresh()?->username)->toBe('zed');

    $other->changeUsername('ama', UsernameOrigin::Admin);

    expect($other->fresh()?->username)->toBe('ama')
        ->and($other->usernameSnapshot()->origin)->toBe(UsernameOrigin::Admin);
});

it('carries the reason on the exception without naming anyone', function (): void {
    releaser();
    $other = User::create(['email' => 'b@example.com', 'username' => 'zed']);

    try {
        $other->changeUsername('ama');
        $this->fail('expected a refusal');
    } catch (UsernameChangeRefused $refused) {
        expect($refused->reservedUsername)->toBe('ama')
            ->and($refused->allowedAt)->toBeNull();
    }
});
