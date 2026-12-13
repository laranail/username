<?php

declare(strict_types=1);

use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Models\UsernameState;
use Simtabi\Laranail\UsernameHistory\Models\UsernameHistory;
use Simtabi\Laranail\UsernameHistory\Tenancy\NullTenantResolver;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryTenancy;
use Simtabi\Laranail\UsernameHistory\Tenancy\UserColumnTenantResolver;

beforeEach(function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
});

function tenanted(): void
{
    config()->set('laranail.username-history.tenancy.resolver', UserColumnTenantResolver::class);
    app()->forgetInstance(Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver::class);
    app()->forgetInstance(UsernameHistoryStore::class);
}

it('stamps no tenant by default, so a non-tenant application is unchanged', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);

    expect(app(Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver::class))->toBeInstanceOf(NullTenantResolver::class)
        ->and(UsernameHistory::query()->whereNotNull('tenant_id')->count())->toBe(0)
        ->and($user->usernameSnapshot()->tenantId)->toBeNull();
});

it('stamps the tenant on the release and the state, read off the user column', function (): void {
    tenanted();
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama', 'tenant_id' => 'acme']);
    $user->update(['username' => 'kofi']);

    expect(UsernameHistory::query()->value('tenant_id'))->toBe('acme')
        ->and($user->usernameSnapshot()->tenantId)->toBe('acme');
});

it('falls back to no tenant when the configured resolver is not one', function (): void {
    config()->set('laranail.username-history.tenancy.resolver', stdClass::class);
    app()->forgetInstance(Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver::class);

    expect(app(Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver::class))->toBeInstanceOf(NullTenantResolver::class);
});

it('deletes a whole tenant\'s history and nobody else\'s', function (): void {
    tenanted();

    foreach (['acme', 'globex'] as $tenant) {
        $user = User::create(['email' => $tenant . '@example.com', 'username' => $tenant . '1', 'tenant_id' => $tenant]);
        $user->update(['username' => $tenant . '2']);
    }

    $store = app(UsernameHistoryStore::class);

    expect($store)->toBeInstanceOf(UsernameHistoryTenancy::class)
        ->and($store->forgetTenant('acme'))->toBe(2)
        ->and(UsernameHistory::query()->pluck('tenant_id')->all())->toBe(['globex'])
        ->and(UsernameState::query()->pluck('tenant_id')->all())->toBe(['globex']);
});

it('purges an account\'s rows in a tenancy context other than the one that wrote them', function (): void {
    tenanted();
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama', 'tenant_id' => 'acme']);
    $user->update(['username' => 'kofi']);

    // A console command months later has no tenant at all.
    config()->set('laranail.username-history.tenancy.resolver', NullTenantResolver::class);
    app()->forgetInstance(Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver::class);
    app()->forgetInstance(UsernameHistoryStore::class);

    $user->delete();

    expect(UsernameHistory::query()->count())->toBe(0)
        ->and(UsernameState::query()->count())->toBe(0);
});
