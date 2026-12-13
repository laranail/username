<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Models\UsernameState;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\Member;
use Simtabi\Laranail\UsernameHistory\Models\UsernameHistory;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\SoftUser;

beforeEach(function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
});

it('exposes the archive as a morph-many and the facts as a morph-one', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    expect($user->usernameHistory())->toBeInstanceOf(MorphMany::class)
        ->and($user->usernameState())->toBeInstanceOf(MorphOne::class);

    $user->update(['username' => 'kofi']);

    expect($user->usernameHistory)->toHaveCount(1)
        ->and($user->usernameHistory->first())->toBeInstanceOf(UsernameHistory::class)
        ->and($user->usernameState)->toBeInstanceOf(UsernameState::class);
});

it('reaches the account from a release and from the state row', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);

    expect($user->usernameHistory()->firstOrFail()->user)->toBeInstanceOf(User::class)
        ->and($user->usernameHistory()->firstOrFail()->user->getKey())->toBe($user->getKey())
        ->and($user->usernameState()->firstOrFail()->user->getKey())->toBe($user->getKey());
});

it('eager loads both relations in one query each', function (): void {
    foreach (['a', 'b', 'c'] as $name) {
        User::create(['email' => $name . '@example.com', 'username' => $name . '1'])->update(['username' => $name . '2']);
    }

    DB::enableQueryLog();
    $users = User::with(['usernameHistory', 'usernameState'])->get();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($users)->toHaveCount(3)
        ->and($queries)->toBe(3)
        ->and($users->every(fn (User $user): bool => $user->relationLoaded('usernameHistory')))->toBeTrue();
});

it('shares the tables between several authenticatable models without mixing them up', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $member = Member::create(['handle' => 'ama']);
    $user->update(['username' => 'kofi']);
    $member->update(['handle' => 'esi']);

    expect($user->usernameHistory()->count())->toBe(1)
        ->and($member->usernameHistory()->count())->toBe(1)
        ->and(UsernameHistory::query()->count())->toBe(2)
        ->and($user->usernameHistory()->firstOrFail()->user_type)->toBe(User::class)
        ->and($member->usernameHistory()->firstOrFail()->user_type)->toBe(Member::class);
});

it('finds releases of one handle however it was typed', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);

    expect(UsernameHistory::query()->named('  AMA ')->count())->toBe(1)
        ->and(UsernameHistory::query()->named('kofi')->count())->toBe(0)
        ->and(UsernameHistory::query()->releasedSince(now()->subMinute())->count())->toBe(1)
        ->and(UsernameHistory::query()->releasedSince(now()->addMinute())->count())->toBe(0);
});

it('purges the archive and the state when the account is really deleted', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);

    $user->delete();

    expect(UsernameHistory::query()->count())->toBe(0)
        ->and(UsernameState::query()->count())->toBe(0);
});

it('keeps the history of an account that is only soft deleted', function (): void {
    $user = SoftUser::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);

    $user->delete();

    expect(UsernameHistory::query()->count())->toBe(1)
        ->and(UsernameState::query()->count())->toBe(1);

    $user->forceDelete();

    expect(UsernameHistory::query()->count())->toBe(0)
        ->and(UsernameState::query()->count())->toBe(0);
});
