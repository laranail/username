<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\User;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\Member;
use Simtabi\Laranail\UsernameHistory\Events\UsernameChanged;
use Simtabi\Laranail\UsernameHistory\Support\UsernameOrigin;
use Simtabi\Laranail\UsernameHistory\Tests\Fixtures\ThrowingStore;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;

beforeEach(function (): void {
    config()->set('laranail.username-history.reserve_days', 0);
});

function account(string $username = 'ama'): User
{
    return User::create(['email' => 'ama@example.com', 'username' => $username]);
}

it('stamps when and how a username was first set, and releases nothing', function (): void {
    $user = account();

    $snapshot = $user->usernameSnapshot();

    expect($snapshot->setAt)->not->toBeNull()
        ->and($snapshot->origin)->toBe(UsernameOrigin::Chosen)
        ->and($user->hasChosenUsername())->toBeTrue()
        ->and($user->previousUsernames())->toBe([]);
});

it('stamps nothing for an account created without a username', function (): void {
    $user = User::create(['email' => 'ama@example.com']);

    expect($user->usernameState()->exists())->toBeFalse()
        ->and($user->usernameSnapshot()->known())->toBeFalse();
});

it('releases the old handle, carrying the facts of the handle it was, when a different one is saved', function (): void {
    $user = account('ama');
    $firstSetAt = $user->usernameSetAt();

    $this->travel(3)->days();
    $user->update(['username' => 'kofi']);

    $releases = $user->previousUsernames();

    expect($releases)->toHaveCount(1)
        ->and($releases[0]->username)->toBe('ama')
        ->and($releases[0]->origin)->toBe(UsernameOrigin::Chosen)
        // set_at on the release is when 'ama' was set, not when it was released.
        ->and($releases[0]->setAt?->equalTo($firstSetAt))->toBeTrue()
        ->and($releases[0]->releasedAt->greaterThan($firstSetAt))->toBeTrue()
        ->and($user->usernameSetAt()?->greaterThan($firstSetAt))->toBeTrue();
});

it('treats a change of case or surrounding space as the same handle', function (): void {
    $user = account('ama');

    $user->update(['username' => 'AMA']);
    $user->update(['username' => ' ama ']);

    expect($user->previousUsernames())->toBe([]);
});

it('records nothing for a save that leaves the username alone', function (): void {
    $user = account();

    $user->update(['email' => 'other@example.com']);

    expect($user->previousUsernames())->toBe([]);
});

it('records the origin given, and does not let it leak into the next save', function (): void {
    $user = new User(['email' => 'ama@example.com', 'username' => 'user8841'])
        ->withUsernameOrigin(UsernameOrigin::Generated);
    $user->save();

    expect($user->hasChosenUsername())->toBeFalse()
        ->and($user->usernameSnapshot()->origin)->toBe(UsernameOrigin::Generated);

    // The next save carries no origin of its own, so it is the holder choosing.
    $user->update(['username' => 'ama']);

    expect($user->hasChosenUsername())->toBeTrue()
        // The release describes the handle it was: a generated one.
        ->and($user->previousUsernames()[0]->origin)->toBe(UsernameOrigin::Generated);
});

it('changes a username atomically through changeUsername and says so after the commit', function (): void {
    Event::fake([UsernameChanged::class]);
    $user = account('ama');

    $user->changeUsername('kofi');

    expect($user->fresh()?->username)->toBe('kofi')
        ->and($user->previousUsernames()[0]->username)->toBe('ama');

    Event::assertDispatched(
        UsernameChanged::class,
        static fn (UsernameChanged $event): bool => $event->userType === User::class
            && $event->userId === sprintf('%d', $user->getAuthIdentifier())
            && $event->origin === 'chosen',
    );
});

it('carries no handle in the event, so a listener cannot rebuild the record in a log', function (): void {
    $properties = array_map(
        static fn (ReflectionProperty $property): string => $property->getName(),
        (new ReflectionClass(UsernameChanged::class))->getProperties(),
    );

    expect($properties)->toBe(['userType', 'userId', 'origin', 'changedAt']);
});

it('refuses an empty username', function (): void {
    expect(static fn () => account()->changeUsername('   '))->toThrow(InvalidArgumentException::class);
});

it('lists releases newest first, with their times', function (): void {
    $user = account('a1');

    foreach (['a2', 'a3', 'a4'] as $next) {
        $this->travel(1)->hours();
        $user->update(['username' => $next]);
    }

    $names = array_map(static fn ($release): string => $release->username, $user->previousUsernames(10));
    $times = $user->usernameChangedAt(10);

    expect($names)->toBe(['a3', 'a2', 'a1'])
        ->and($times)->toHaveCount(3)
        ->and($times[0]->greaterThan($times[2]))->toBeTrue()
        ->and($user->previousUsernames(2))->toHaveCount(2);
});

it('keeps only the newest keep-N releases when nothing is reserved', function (): void {
    config()->set('laranail.username-history.keep', 2);
    $user = account('a1');

    foreach (['a2', 'a3', 'a4', 'a5'] as $next) {
        $this->travel(1)->minutes();
        $user->update(['username' => $next]);
    }

    $names = array_map(static fn ($release): string => $release->username, $user->previousUsernames(10));

    expect($names)->toBe(['a4', 'a3']);
});

it('records one release when the same handle is released twice in a row', function (): void {
    $user = account('ama');
    $store = app(UsernameHistoryStore::class);

    $store->record($user, 'ama');
    $store->record($user, 'AMA');

    expect($user->usernameHistory()->count())->toBe(1);
});

it('knows every handle an account has held, current or released', function (): void {
    $user = account('ama');
    $user->update(['username' => 'kofi']);

    expect($user->hasHeldUsername('kofi'))->toBeTrue()
        ->and($user->hasHeldUsername('AMA'))->toBeTrue()
        ->and($user->hasHeldUsername('nobody'))->toBeFalse();
});

it('reads the username from the column the model names', function (): void {
    $member = Member::create(['handle' => 'ama']);
    $member->update(['handle' => 'kofi']);

    expect($member->previousUsernames()[0]->username)->toBe('ama')
        ->and($member->usernameState()->exists())->toBeTrue();
});

it('leaves the column unchanged when the history cannot be written', function (): void {
    $user = account('ama');
    app()->instance(UsernameHistoryStore::class, new ThrowingStore);

    expect(static fn () => $user->changeUsername('kofi'))->toThrow(RuntimeException::class);

    // changeUsername() wrote the column and the history in one transaction, so neither survives.
    expect(DB::table('users')->where('id', $user->getKey())->value('username'))->toBe('ama');
});
