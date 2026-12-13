<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\ExpectationFailedException;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Events\UsernameChanged;
use Simtabi\Laranail\Username\Tests\Fixtures\PlainUser;
use Simtabi\Laranail\Username\AuthKit\AuthKitUsernameHistory;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\AuthKit\Contracts\UsernameHistoryInterface;
use Simtabi\Laranail\Username\Providers\UsernameServiceProvider;
use Simtabi\Laranail\Username\Tests\Fixtures\ForgetfulAuthKitHistory;
use Simtabi\Laranail\AuthKit\Events\UsernameChanged as AuthKitUsernameChanged;

/**
 * The adapter against authkit's own contract and its profile action's call order.
 *
 * authkit's `UpdateUserProfileInformation` lower-cases the handle, then in one transaction calls
 * `remember($user, $previous)` and only afterwards writes the new column. `changeLike()` repeats
 * that order, so what is proven is the sequence authkit really performs.
 */
/**
 * Pest allows one base case per folder, so the switch is thrown the way a deployment throws it --
 * config on, then the provider's own registration -- rather than through a second case class.
 */
function enableAuthKitAdapter(): void
{
    config()->set('laranail.username.authkit.adapter', true);
    config()->set('laranail.authkit.usernames.history', true);

    $provider = app()->getProvider(UsernameServiceProvider::class);
    (new ReflectionMethod($provider, 'registerAuthKitAdapter'))->invoke($provider);
}

function authkitHistory(): UsernameHistoryInterface
{
    return app(UsernameHistoryInterface::class);
}

function changeLike(PlainUser $user, string $to): void
{
    $user->getConnection()->transaction(function () use ($user, $to): void {
        authkitHistory()->remember($user, currentHandle($user));
        $user->forceFill(['username' => mb_strtolower(trim($to))])->save();
    });
}

function usernameOf(PlainUser $user): mixed
{
    return $user->fresh()?->getAttribute('username');
}

function currentHandle(PlainUser $user): string
{
    $handle = $user->getAttribute('username');

    return is_string($handle) ? $handle : '';
}

function keyOf(PlainUser $user): string
{
    $key = $user->getKey();

    return is_int($key) || is_string($key) ? (string) $key : '';
}

/** @return list<Carbon\CarbonImmutable> */
function timeline(PlainUser $user): array
{
    $changes = authkitHistory()->changedAt($user->fresh() ?? $user);

    expect($changes)->not->toBeNull();

    return $changes ?? [];
}

function plainUser(string $handle): PlainUser
{
    return PlainUser::query()->create(['email' => $handle . '@example.test', 'username' => $handle]);
}

/** Shared by the positive and the negative control. */
function assertOwnHandleAllowed(UsernameHistoryInterface $history, string $handle, PlainUser $user): void
{
    expect($history->heldByAnother($handle, $user))->toBeFalse();
}

beforeEach(function (): void {
    enableAuthKitAdapter();
    $this->user = plainUser('ama');
    $this->other = plainUser('kofi');
});

it('binds nothing while the switch is off, though authkit is present', function (): void {
    // The control for the one below: the contract type exists in this suite either way.
    expect(interface_exists(UsernameHistoryInterface::class))->toBeTrue();
    app()->forgetInstance(UsernameHistoryInterface::class);
    unset(app()[UsernameHistoryInterface::class]);
    config()->set('laranail.username.authkit.adapter', false);

    $provider = app()->getProvider(UsernameServiceProvider::class);
    (new ReflectionMethod($provider, 'registerAuthKitAdapter'))->invoke($provider);

    expect(app()->bound(UsernameHistoryInterface::class))->toBeFalse();
});

it('is bound in place of authkit, and answers authkit\'s whole contract', function (): void {
    expect(authkitHistory())->toBeInstanceOf(AuthKitUsernameHistory::class);

    $methods = array_map(
        static fn (ReflectionMethod $method): string => $method->getName(),
        (new ReflectionClass(UsernameHistoryInterface::class))->getMethods(),
    );
    sort($methods);

    // The size of what is inspected: the contract has six methods. A drifted copy of it, or a
    // method added upstream, fails here instead of going unexercised below.
    expect($methods)->toBe(['changeAllowedAt', 'changedAt', 'forget', 'heldByAnother', 'remember', 'rule']);
    expect(count(array_filter($methods, fn (string $m): bool => method_exists(AuthKitUsernameHistory::class, $m))))->toBe(6);
});

it('keeps nothing and refuses nothing while authkit history is off, and still stamps the cooldown', function (): void {
    config()->set('laranail.authkit.usernames.history', false);

    changeLike($this->user, 'ama2');

    expect(authkitHistory()->rule($this->user))->toBeNull();
    expect(authkitHistory()->changedAt($this->user))->toBeNull();
    expect(authkitHistory()->heldByAnother('ama', $this->other))->toBeFalse();
    expect(DB::table('username_histories')->count())->toBe(0);
    // The state row is the cooldown's source, and authkit's cooldown works with history off.
    expect(DB::table('username_states')->count())->toBe(1);
});

it('remembers a released handle and reserves it against another account, in the rule too', function (): void {
    changeLike($this->user, 'ama2');

    expect(DB::table('username_histories')->where('username', 'ama')->count())->toBe(1);
    expect(authkitHistory()->heldByAnother('ama', $this->other))->toBeTrue();

    $rule = authkitHistory()->rule($this->other);
    expect($rule)->not->toBeNull();
    expect(Validator::make(['username' => 'ama'], ['username' => [$rule]])->fails())->toBeTrue();
    // The control: a handle nobody released passes the same rule.
    expect(Validator::make(['username' => 'fresh'], ['username' => [$rule]])->fails())->toBeFalse();
});

it('lets an account take its own old handle back, and a broken implementation does not', function (): void {
    changeLike($this->user, 'ama2');

    assertOwnHandleAllowed(authkitHistory(), 'ama', $this->user);

    // The negative control: the same assertion must fail on the defective implementation.
    $broken = new ForgetfulAuthKitHistory(app(UsernameHistoryStore::class));
    $broken->remember($this->user, 'ama');

    expect(fn () => assertOwnHandleAllowed($broken, 'ama', $this->user))->toThrow(ExpectationFailedException::class);
});

it('reserves nothing once the window has passed, or when it is zero, and still records', function (): void {
    changeLike($this->user, 'ama2');

    expect(authkitHistory()->heldByAnother('ama', $this->other))->toBeTrue();

    $this->travel(31)->days();
    expect(authkitHistory()->heldByAnother('ama', $this->other))->toBeFalse();
    $this->travelBack();

    config()->set('laranail.username.reserve_days', 0);
    expect(authkitHistory()->heldByAnother('ama', $this->other))->toBeFalse();
    expect(authkitHistory()->changedAt($this->user))->toHaveCount(1);
});

it('compares handles whatever their case', function (): void {
    changeLike($this->user, 'AMA2');

    expect(usernameOf($this->user))->toBe('ama2');
    expect(authkitHistory()->heldByAnother('AMA', $this->other))->toBeTrue();
});

it('reports the timeline newest first, as instants and never as handles', function (): void {
    foreach (range(2, 13) as $n) {
        $this->travel(1)->hours();
        changeLike($this->user, 'ama' . $n);
    }

    $changes = timeline($this->user);

    expect($changes)->toHaveCount(12);
    expect($changes[0]->greaterThan($changes[11]))->toBeTrue();
    expect($changes[0])->toBeInstanceOf(Carbon\CarbonImmutable::class);
});

it('reads the cooldown from the state row, and a zero setting means none', function (): void {
    changeLike($this->user, 'ama2');
    expect(authkitHistory()->changeAllowedAt($this->user))->toBeNull();

    config()->set('laranail.username.change_every_days', 7);
    changeLike($this->user->fresh(), 'ama3');

    $allowed = authkitHistory()->changeAllowedAt($this->user);
    expect($allowed)->not->toBeNull();
    expect((int) round(now()->diffInDays($allowed, true)))->toBe(7);

    $this->travel(8)->days();
    expect(authkitHistory()->changeAllowedAt($this->user))->toBeNull();
});

it('forgets everything, with history on or off', function (): void {
    changeLike($this->user, 'ama2');
    config()->set('laranail.authkit.usernames.history', false);

    authkitHistory()->forget($this->user);

    expect(DB::table('username_histories')->count())->toBe(0);
    expect(DB::table('username_states')->where('user_id', $this->user->getKey())->count())->toBe(0);
    config()->set('laranail.authkit.usernames.history', true);
    expect(authkitHistory()->heldByAnother('ama', $this->other))->toBeFalse();
});

it('forwards authkit\'s event with an origin and no handle, for a model without the trait only', function (): void {
    Event::fake([UsernameChanged::class]);

    changeLike($this->user, 'ama2');
    event(new AuthKitUsernameChanged(PlainUser::class, keyOf($this->user), '2026-12-12T10:00:00+00:00'));

    Event::assertDispatchedTimes(UsernameChanged::class, 1);
    Event::assertDispatched(UsernameChanged::class, function (UsernameChanged $event): bool {
        $values = array_map('strval', get_object_vars($event));

        expect(array_keys($values))->toBe(['userType', 'userId', 'origin', 'changedAt']);
        expect($event->origin)->toBe('chosen');
        expect($event->changedAt)->toBe('2026-12-12T10:00:00+00:00');
        // Neither the old nor the new handle is anywhere in the event.
        expect(implode('|', $values))->not->toContain('ama2')->not->toContain('|ama|');

        return true;
    });

    // The negative control: a model with the trait has announced it itself, so nothing is added.
    event(new AuthKitUsernameChanged(User::class, '1', '2026-12-12T10:00:00+00:00'));
    Event::assertDispatchedTimes(UsernameChanged::class, 1);
});
