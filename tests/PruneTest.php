<?php

declare(strict_types=1);

use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Models\UsernameHistory;

/** An account with five releases, a1..a5 released, a6 current, one minute apart. */
function churned(): User
{
    $user = User::create(['email' => 'a@example.com', 'username' => 'a1']);

    foreach (['a2', 'a3', 'a4', 'a5', 'a6'] as $next) {
        test()->travel(1)->minutes();
        $user->update(['username' => $next]);
    }

    return $user;
}

it('trims every account to keep-N, newest kept, when nothing is reserved', function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
    config()->set('laranail.username-history.keep', 50);
    $user = churned();

    $this->artisan('laranail::username-history.prune', ['--keep' => 2])
        ->expectsOutputToContain('Pruned 3 entries across 1 user, keeping 2 per user.')
        ->assertSuccessful();

    expect(UsernameHistory::query()->orderBy('id')->pluck('username')->all())->toBe(['a4', 'a5'])
        ->and($user->previousUsernames(10))->toHaveCount(2);
});

it('never removes a release a reserved handle depends on, whatever keep says', function (): void {
    config()->set('laranail.username-history.reserve_days', 30);
    config()->set('laranail.username-history.keep', 50);
    churned();

    $this->artisan('laranail::username-history.prune', ['--keep' => 1])->assertSuccessful();

    // All five were released minutes ago, so all five are still reserved.
    expect(UsernameHistory::query()->count())->toBe(5);

    $this->travel(31)->days();

    $this->artisan('laranail::username-history.prune', ['--keep' => 1])->assertSuccessful();

    expect(UsernameHistory::query()->count())->toBe(1);
});

it('can prune one account', function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
    config()->set('laranail.username-history.keep', 50);
    $one = churned();
    $two = User::create(['email' => 'b@example.com', 'username' => 'b1']);
    $two->update(['username' => 'b2']);

    $this->artisan('laranail::username-history.prune', ['--user' => $one->getKey(), '--keep' => 1])->assertSuccessful();

    expect($one->usernameHistory()->count())->toBe(1)
        ->and($two->usernameHistory()->count())->toBe(1);
});

it('fails with a message when there is no user model to prune', function (): void {
    config()->set('auth.providers.users.model', null);

    $this->artisan('laranail::username-history.prune')
        ->expectsOutputToContain('No Eloquent user model')
        ->assertFailed();
});

it('prunes through the trait too', function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
    config()->set('laranail.username-history.keep', 50);
    $user = churned();

    expect($user->pruneUsernameHistory(3))->toBe(2)
        ->and($user->usernameHistory()->count())->toBe(3);
});
