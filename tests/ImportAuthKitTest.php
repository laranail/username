<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Models\UsernameState;
use Simtabi\Laranail\Username\Models\UsernameHistory;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;

const ACCOUNT_KEY_CLASS = 'Simtabi\\Laranail\\AuthKit\\Support\\AccountKey';

beforeEach(function (): void {
    config()->set('laranail.username.reserve_days', 30);
    config()->set('laranail.username.change_every_days', 30);
    config()->set('laranail.authkit.guard', 'web');
    Schema::create('authkit_username_history', function (Blueprint $table): void {
        $table->id();
        $table->string('account_key');
        $table->string('username');
        // authkit's own column is an unsigned integer, which MySQL and PostgreSQL will not let a test fill
        // with text. A string column holds the same epoch seconds and lets the unreadable-time case run
        // on every driver rather than only on SQLite's lenient typing.
        $table->string('released_at', 32);
    });
});

/** An account whose package rows are cleared, as an account that predates the package would be. */
function legacyAccount(string $email, string $username): User
{
    $user = User::create(['email' => $email, 'username' => $username]);
    UsernameHistory::query()->delete();
    UsernameState::query()->delete();

    return $user;
}

/** @param list<array{0: string, 1: int|string}> $rows */
function authkitRows(User $user, array $rows): void
{
    $key = app(ACCOUNT_KEY_CLASS)->for($user, 'web');

    foreach ($rows as [$username, $at]) {
        DB::table('authkit_username_history')->insert(['account_key' => $key, 'username' => $username, 'released_at' => $at]);
    }
}

it('writes nothing without --apply, and says so', function (): void {
    $user = legacyAccount('a@example.com', 'kofi');
    authkitRows($user, [['ama', now()->subDays(3)->getTimestamp()]]);

    $this->artisan('laranail::username.import-authkit')->expectsOutputToContain('Dry run: nothing was written')->assertSuccessful();

    expect(UsernameHistory::query()->count())->toBe(0)->and(UsernameState::query()->count())->toBe(0);
});

it('keeps each release instant, chains set_at, marks every change chosen, and carries the cooldown', function (): void {
    $user = legacyAccount('a@example.com', 'kofi');
    $first = now()->subDays(40)->getTimestamp();
    $second = now()->subDays(3)->getTimestamp();
    authkitRows($user, [['Ama', $first], ['yaw', $second]]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->assertSuccessful();

    $rows = UsernameHistory::query()->orderBy('released_at')->get();
    expect($rows->pluck('username')->all())->toBe(['ama', 'yaw'])
        ->and($rows->map(fn ($r) => $r->released_at->getTimestamp())->all())->toBe([$first, $second])
        ->and($rows->pluck('origin')->unique()->all())->toBe(['chosen'])
        ->and($rows[0]->set_at)->toBeNull()
        ->and($rows[1]->set_at->getTimestamp())->toBe($first);

    $snapshot = $user->usernameSnapshot();
    expect($snapshot->origin)->toBe(UsernameOrigin::Chosen)
        ->and($snapshot->setAt?->getTimestamp())->toBe($second)
        ->and($snapshot->changeAllowedAt)->toBeInstanceOf(CarbonImmutable::class)
        ->and($snapshot->changeAllowedAt->getTimestamp())->toBe($second + 30 * 86400);
});

it('is idempotent: a second run changes nothing', function (): void {
    $user = legacyAccount('a@example.com', 'kofi');
    authkitRows($user, [['ama', now()->subDays(40)->getTimestamp()], ['yaw', now()->subDays(3)->getTimestamp()]]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->assertSuccessful();
    $before = [UsernameHistory::query()->get()->toArray(), UsernameState::query()->get()->toArray()];

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->assertSuccessful();

    expect([UsernameHistory::query()->get()->toArray(), UsernameState::query()->get()->toArray()])->toEqual($before);
});

it('leaves an existing state row alone', function (): void {
    $user = legacyAccount('a@example.com', 'kofi');
    $at = now()->subDays(2)->toImmutable();
    app(UsernameHistoryStore::class)->usernameChanged($user, null, UsernameOrigin::Generated, $at);
    authkitRows($user, [['ama', now()->subDays(40)->getTimestamp()]]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->expectsOutputToContain('State rows created: 0')->assertSuccessful();

    expect(UsernameHistory::query()->count())->toBe(1)
        ->and($user->usernameSnapshot()->origin)->toBe(UsernameOrigin::Generated)
        ->and($user->usernameSnapshot()->setAt?->getTimestamp())->toBe($at->getTimestamp());
});

it('imports only the account\'s own rows and gives an account with none no state (negative control)', function (): void {
    $mine = legacyAccount('a@example.com', 'kofi');
    $other = legacyAccount('b@example.com', 'esi');
    authkitRows($mine, [['ama', now()->subDays(5)->getTimestamp()]]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->assertSuccessful();

    expect($other->usernameHistory()->count())->toBe(0)
        ->and(UsernameState::query()->where('user_id', $other->getKey())->exists())->toBeFalse()
        ->and($mine->usernameHistory()->count())->toBe(1);
});

it('never invents a handle: what lands is exactly what authkit held', function (): void {
    $user = legacyAccount('a@example.com', 'kofi');
    authkitRows($user, [['Ama', now()->subDays(9)->getTimestamp()], ['yaw', now()->subDays(2)->getTimestamp()]]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->assertSuccessful();

    $held = DB::table('authkit_username_history')->pluck('username')->map(fn ($u) => Username::normalise($u))->sort()->values()->all();
    expect(UsernameHistory::query()->pluck('username')->sort()->values()->all())->toBe($held)
        ->and(UsernameHistory::query()->where('username', 'kofi')->exists())->toBeFalse();
});

it('skips and counts rows it cannot read, and the counts add up to the denominator', function (): void {
    $user = legacyAccount('a@example.com', 'kofi');
    authkitRows($user, [['ama', now()->subDays(9)->getTimestamp()], ['  ', now()->subDays(8)->getTimestamp()], ['yaw', 'not-a-time']]);
    DB::table('authkit_username_history')->insert(['account_key' => hash('sha256', 'a deleted account'), 'username' => 'ghost', 'released_at' => 1]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])
        ->expectsTable(['', 'Rows'], [
            ["authkit's table (denominator)", 4],
            ['matched to accounts in this run', 3],
            ['imported', 1],
            ['skipped: already present', 0],
            ['skipped: empty handle', 1],
            ['skipped: unreadable time', 1],
            ['not matched to an account in this run', 1],
        ])
        ->assertSuccessful();

    expect(UsernameHistory::query()->count())->toBe(1);
});

it('reads in chunks and resumes after a given account', function (): void {
    $users = [];

    foreach (['a', 'b', 'c'] as $i => $name) {
        $users[$i] = legacyAccount("{$name}@example.com", "user{$name}");
        authkitRows($users[$i], [["old{$name}", now()->subDays(5)->getTimestamp()]]);
    }

    $this->artisan('laranail::username.import-authkit', ['--apply' => true, '--chunk' => 1, '--after' => Username::text($users[0]->getKey())])->assertSuccessful();

    expect(UsernameHistory::query()->pluck('username')->sort()->values()->all())->toBe(['oldb', 'oldc']);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true, '--chunk' => 1])->assertSuccessful();

    expect(UsernameHistory::query()->count())->toBe(3);
});

it('stamps the tenant the way the store does', function (): void {
    config()->set('laranail.username.tenancy.resolver', Simtabi\Laranail\Username\Tenancy\UserColumnTenantResolver::class);
    app()->forgetInstance(Simtabi\Laranail\Username\Contracts\TenantResolver::class);
    app()->forgetInstance(UsernameHistoryStore::class);
    $user = User::create(['email' => 'a@example.com', 'username' => 'kofi', 'tenant_id' => 'acme']);
    UsernameHistory::query()->delete();
    UsernameState::query()->delete();
    authkitRows($user, [['ama', now()->subDays(5)->getTimestamp()]]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->assertSuccessful();

    expect(UsernameHistory::query()->value('tenant_id'))->toBe('acme')->and(UsernameState::query()->value('tenant_id'))->toBe('acme');
});

it('fails with a clear message when authkit\'s table is absent', function (): void {
    Schema::drop('authkit_username_history');

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])
        ->expectsOutputToContain('does not exist, so there is nothing to import')
        ->assertFailed();
});

it('refuses contradictory flags and a bad chunk size', function (): void {
    $this->artisan('laranail::username.import-authkit', ['--apply' => true, '--dry-run' => true])->assertFailed();
    $this->artisan('laranail::username.import-authkit', ['--chunk' => 0])->assertFailed();
});

it('carries the cooldown of an account that never released a handle, from username_set_at', function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->timestamp('username_set_at')->nullable());
    $user = legacyAccount('a@example.com', 'kofi');
    $none = legacyAccount('b@example.com', 'esi');
    $at = now()->subDays(3)->startOfSecond();
    DB::table('users')->where('id', $user->getKey())->update(['username_set_at' => $at]);

    $this->artisan('laranail::username.import-authkit')->assertSuccessful();
    expect(UsernameState::query()->count())->toBe(0);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->expectsOutputToContain('State rows created: 1')->assertSuccessful();

    expect($user->usernameSnapshot()->setAt?->getTimestamp())->toBe($at->getTimestamp())
        ->and($user->usernameSnapshot()->changeAllowedAt?->getTimestamp())->toBe($at->getTimestamp() + 30 * 86400)
        ->and(UsernameState::query()->where('user_id', $none->getKey())->exists())->toBeFalse()
        ->and(UsernameHistory::query()->count())->toBe(0);
});

it('prefers username_set_at to the newest release', function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->timestamp('username_set_at')->nullable());
    $user = legacyAccount('a@example.com', 'kofi');
    $at = now()->subDays(1)->startOfSecond();
    DB::table('users')->where('id', $user->getKey())->update(['username_set_at' => $at]);
    authkitRows($user, [['ama', now()->subDays(20)->getTimestamp()]]);

    $this->artisan('laranail::username.import-authkit', ['--apply' => true])->assertSuccessful();

    expect($user->usernameSnapshot()->setAt?->getTimestamp())->toBe($at->getTimestamp());
});

it('looks authkit\'s rows up by account key for each chunk, never by reading the whole table', function (): void {
    $user = legacyAccount('a@example.com', 'kofi');
    authkitRows($user, [['ama', now()->subDays(5)->getTimestamp()]]);
    DB::enableQueryLog();

    $this->artisan('laranail::username.import-authkit')->assertSuccessful();

    $reads = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => preg_match('/from [`"]authkit_username_history[`"]/', $q) === 1 && str_contains($q, 'account_key'));
    expect($reads)->not->toBeEmpty()->and($reads->every(fn ($q) => preg_match('/[`"]account_key[`"] in/', $q) === 1))->toBeTrue();
});
