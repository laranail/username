<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Support\Confusables;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Models\UsernameState;
use Simtabi\Laranail\Username\Events\UsernameRefused;
use Simtabi\Laranail\Username\Models\UsernameHistory;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Availability\Availability;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Contracts\UsernameReservations;
use Simtabi\Laranail\Username\Exceptions\UsernameChangeRefused;

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
});

function availabilityOf(string $username, ?User $for = null): Availability
{
    return app(UsernameManager::class)->check($username, $for)->availability;
}

it('records who renamed an account and why', function (): void {
    $admin = User::create(['email' => 'admin@example.com', 'username' => 'staffer']);
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    $user->changeUsername('kofi', UsernameOrigin::Admin, $admin, 'impersonation report 4411');

    $release = $user->previousUsernames(1)[0];

    expect($release->username)->toBe('ama')
        ->and($release->changedByType)->toBe($admin->getMorphClass())
        ->and($release->changedById)->toBe(strval($admin->getKey()))
        ->and($release->reason)->toBe('impersonation report 4411');

    // Control: a holder's own change records nobody.
    $user->changeUsername('yaw');
    $own = $user->previousUsernames(1)[0];

    expect($own->username)->toBe('kofi')->and($own->changedById)->toBeNull()->and($own->reason)->toBeNull();
});

it('reports a refusal by reason and code, never by handle', function (): void {
    Event::fake([UsernameRefused::class]);
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);

    expect(fn () => $user->changeUsername('admin'))->toThrow(UsernameChangeRefused::class);

    Event::assertDispatched(UsernameRefused::class, fn (UsernameRefused $event): bool => $event->reason === 'invalid' && $event->codes === ['reserved_word']);
    Event::assertDispatchedTimes(UsernameRefused::class, 1);

    expect(array_keys(get_object_vars(new UsernameRefused('t', '1', 'invalid'))))->toBe(['userType', 'userId', 'reason', 'codes']);

    $user->changeUsername('kofi');
    Event::assertDispatchedTimes(UsernameRefused::class, 1);
});

it('purges a deleted account\'s handles at once by default', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);
    $user->forceDelete();

    expect(availabilityOf('ama'))->toBe(Availability::Available)
        ->and(availabilityOf('kofi'))->toBe(Availability::Available)
        ->and(UsernameHistory::query()->count())->toBe(0);
});

it('keeps a deleted account\'s handles reserved for as long as asked, then sweeps them', function (): void {
    config()->set('laranail.username.hold_after_delete_days', 60);
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);
    $user->forceDelete();

    // The handle it held at the end and the one it released earlier are both held.
    expect(availabilityOf('kofi'))->toBe(Availability::Reserved)
        ->and(availabilityOf('ama'))->toBe(Availability::Reserved)
        ->and(availabilityOf('unrelated'))->toBe(Availability::Available);

    // Past the ordinary window, still inside the hold.
    $this->travel(45)->days();
    expect(availabilityOf('kofi'))->toBe(Availability::Reserved);

    $this->artisan('laranail::username.prune')->assertSuccessful();
    expect(UsernameHistory::query()->count())->toBe(2);

    $this->travel(20)->days();
    expect(availabilityOf('kofi'))->toBe(Availability::Available);

    $this->artisan('laranail::username.prune')->assertSuccessful();
    expect(UsernameHistory::query()->count())->toBe(0);
});

it('holds nothing for a hold of zero with the window at zero', function (): void {
    config()->set('laranail.username.reserve_days', 0);
    config()->set('laranail.username.hold_after_delete_days', 0);
    User::create(['email' => 'a@example.com', 'username' => 'ama'])->forceDelete();

    expect(availabilityOf('ama'))->toBe(Availability::Available);
});

it('frees a reserved handle for an administrator, and only that handle', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'ama']);
    $user->update(['username' => 'kofi']);
    $user->update(['username' => 'yaw']);

    expect(availabilityOf('ama'))->toBe(Availability::Reserved);

    $this->artisan('laranail::username.release', ['username' => 'ama', '--force' => true])
        ->expectsOutputToContain('Freed [ama]')
        ->assertSuccessful();

    expect(availabilityOf('ama'))->toBe(Availability::Available)
        ->and(availabilityOf('kofi'))->toBe(Availability::Reserved);

    $this->artisan('laranail::username.release', ['username' => 'ama', '--force' => true])
        ->expectsOutputToContain('was not reserved')
        ->assertSuccessful();
});

it('lets an account with an approved claim hold a reserved name, and nobody else', function (): void {
    $brand = User::create(['email' => 'brand@example.com', 'username' => 'acme']);
    $other = User::create(['email' => 'o@example.com', 'username' => 'zed']);

    expect(fn () => $brand->changeUsername('admin'))->toThrow(UsernameChangeRefused::class);

    $this->artisan('laranail::username.claim', ['username' => 'Admin', 'user' => $brand->getKey(), '--reason' => 'verified owner'])->expectsOutputToContain('may now hold')->assertSuccessful();

    $brand->changeUsername('admin');
    expect($brand->fresh()?->username)->toBe('admin');

    expect(fn () => $other->changeUsername('admin'))->toThrow(UsernameChangeRefused::class);

    // A claim lifts the reserved word and nothing else: a taken name stays taken.
    $this->artisan('laranail::username.claim', ['username' => 'zed', 'user' => $brand->getKey()])->assertSuccessful();
    expect(fn () => $brand->changeUsername('zed'))->toThrow(UsernameChangeRefused::class);

    $this->artisan('laranail::username.claim', ['username' => 'admin', 'user' => $brand->getKey(), '--revoke' => true])->assertSuccessful();
    expect(app(UsernameManager::class)->claims()->holds($brand, 'admin'))->toBeFalse();
});

it('records a claim once however often it is approved', function (): void {
    $brand = User::create(['email' => 'brand@example.com', 'username' => 'acme']);
    $claims = app(UsernameManager::class)->claims();

    $claims->grant($brand, 'admin', 'first');
    $claims->grant($brand, 'ADMIN', 'second');

    expect(DB::table('username_claims')->count())->toBe(1)
        ->and(DB::table('username_claims')->value('reason'))->toBe('second');
});

it('backfills accounts that predate the package, and only them', function (): void {
    DB::table('users')->insert(['email' => 'old@example.com', 'username' => 'paypal', 'created_at' => '2024-01-02 03:04:05', 'updated_at' => '2024-01-02 03:04:05']);
    DB::table('users')->insert(['email' => 'none@example.com', 'username' => null]);
    $old = User::query()->where('email', 'old@example.com')->firstOrFail();

    // Before the backfill the older account's handle is invisible to the lookalike check.
    expect(availabilityOf('paypa1'))->toBe(Availability::Available)
        ->and(UsernameState::query()->count())->toBe(0);

    $this->artisan('laranail::username.backfill', ['--dry-run' => true])->expectsOutputToContain('Would create 1 state row')->assertSuccessful();
    expect(UsernameState::query()->count())->toBe(0);

    $this->artisan('laranail::username.backfill')->expectsOutputToContain('Created 1 state row')->assertSuccessful();

    $snapshot = $old->usernameSnapshot();

    expect(UsernameState::query()->count())->toBe(1)
        ->and($snapshot->origin)->toBe(UsernameOrigin::Generated)
        ->and($snapshot->setAt?->toDateTimeString())->toBe('2024-01-02 03:04:05')
        ->and($old->usernameChangeAllowedAt())->toBeNull()
        ->and(availabilityOf('paypa1'))->toBe(Availability::Taken);

    $this->artisan('laranail::username.backfill')->expectsOutputToContain('Created 0 state rows and fill 0 skeletons')->assertSuccessful();
});

it('fills a missing skeleton on a state row that already exists', function (): void {
    $user = User::create(['email' => 'a@example.com', 'username' => 'paypal']);
    UsernameState::query()->update(['skeleton' => null]);

    $this->artisan('laranail::username.backfill')->expectsOutputToContain('fill 1 skeleton')->assertSuccessful();

    expect($user->usernameState()->value('skeleton'))->toBe(Confusables::skeleton('paypal'));
});

it('refuses a backfill with an origin it does not know', function (): void {
    $this->artisan('laranail::username.backfill', ['--origin' => 'bogus'])->assertFailed();
});

it('reports a handle from the terminal', function (): void {
    User::create(['email' => 'a@example.com', 'username' => 'taken']);

    $this->artisan('laranail::username.check', ['username' => 'admin'])->expectsOutputToContain('reserved_word')->assertFailed();
    $this->artisan('laranail::username.check', ['username' => 'taken'])->expectsOutputToContain('Taken')->assertFailed();
    $this->artisan('laranail::username.check', ['username' => 'fresh.name'])->expectsOutputToContain('Available')->assertSuccessful();
    $this->artisan('laranail::username.check', ['username' => 'taken', '--suggest' => 2])->expectsOutputToContain('Alternatives:')->assertFailed();
});

it('copies authkit\'s history across, once, and says what it left behind', function (): void {
    config()->set('laranail.authkit.guard', 'web');
    Schema::create('authkit_username_history', function (Blueprint $table): void {
        $table->id();
        $table->string('account_key');
        $table->string('username');
        $table->unsignedBigInteger('released_at');
    });

    $keys = app('Simtabi\\Laranail\\AuthKit\\Support\\AccountKey');
    $user = User::create(['email' => 'a@example.com', 'username' => 'kofi']);
    $stamp = 1_700_000_000;

    DB::table('authkit_username_history')->insert([
        ['account_key' => $keys->for($user, 'web'), 'username' => 'Ama', 'released_at' => $stamp],
        ['account_key' => $keys->for($user, 'web'), 'username' => 'yaw', 'released_at' => $stamp + 60],
        ['account_key' => hash('sha256', 'a deleted account'), 'username' => 'ghost', 'released_at' => $stamp],
    ]);

    $this->artisan('laranail::username.import-authkit', ['--dry-run' => true])->expectsOutputToContain('Would copy 2 releases')->assertSuccessful();
    expect(UsernameHistory::query()->count())->toBe(0);

    $this->artisan('laranail::username.import-authkit')
        ->expectsOutputToContain('Copied 2 releases for 1 account')
        ->expectsOutputToContain('1 authkit row(s) belong to accounts that no longer exist')
        ->assertSuccessful();

    expect($user->usernameHistory()->pluck('username')->sort()->values()->all())->toBe(['ama', 'yaw'])
        ->and(availabilityOf('ama'))->toBe(Availability::Available);

    // Released a long time ago, so inside no window; with a recent one it would be reserved.
    $this->artisan('laranail::username.import-authkit')->expectsOutputToContain('Copied 0 releases')->assertSuccessful();
    expect(UsernameHistory::query()->count())->toBe(2);
});

it('exposes the lookalike, hold and free capability on the shipped store', function (): void {
    expect(app(UsernameHistoryStore::class))->toBeInstanceOf(UsernameReservations::class);
});
