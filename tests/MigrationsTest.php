<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\QueryException;
use Simtabi\Laranail\UsernameHistory\Tests\TestCase;

/**
 * The schema, on whatever driver the suite is pointed at.
 *
 * `setUp()` has already run `migrate`, so these start from a migrated database.
 */

/**
 * Non-vacuity, and the whole reason this file can be trusted in CI: a leg whose
 * DB_CONNECTION never reached PHP would otherwise re-run the sqlite suite and report
 * the driver as covered.
 */
it('is running on the driver it was told to run on', function (): void {
    expect(DB::connection()->getDriverName())->toBe(TestCase::targetDriver());
});

it('creates every table and column the package owns', function (): void {
    expect(Schema::hasTable('username_histories'))->toBeTrue()
        ->and(Schema::hasTable('username_states'))->toBeTrue();

    expect(Schema::hasColumns('username_states', [
        'id', 'user_type', 'user_id', 'tenant_id',
        'set_at', 'origin', 'change_required_at', 'change_required_reason',
        'created_at', 'updated_at',
    ]))->toBeTrue();

    expect(Schema::hasColumns('username_histories', [
        'id', 'user_type', 'user_id', 'username', 'set_at', 'origin', 'tenant_id', 'released_at',
    ]))->toBeTrue();
});

it('enforces one state row per user on this driver', function (): void {
    $row = [
        'user_type'  => 'App\\Models\\User',
        'user_id'    => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    DB::table('username_states')->insert($row);

    // The index is unique(user_type, user_id) and NOT (tenant_id, user_type, user_id):
    // NULL is not equal to NULL in a unique index, so including the nullable tenant would
    // accept this duplicate on every driver. MySQL is the reason this runs per driver --
    // its ON DUPLICATE KEY UPDATE ignores the upsert's stated conflict target and uses
    // whatever unique keys exist, so a wrong index duplicates rows there silently rather
    // than failing the way sqlite and pgsql do.
    expect(static fn () => DB::table('username_states')->insert($row))
        ->toThrow(QueryException::class);

    expect(DB::table('username_states')->count())->toBe(1);
});

it('rolls back and migrates again cleanly', function (): void {
    // The guard permits this: `testing` is one of the environments that rebuild their
    // schema as part of normal work.
    $this->artisan('migrate:rollback')->run();

    expect(Schema::hasTable('username_states'))->toBeFalse()
        ->and(Schema::hasTable('username_histories'))->toBeFalse();

    $this->artisan('migrate')->run();

    expect(Schema::hasTable('username_states'))->toBeTrue()
        ->and(Schema::hasColumns('username_histories', ['username', 'released_at']))->toBeTrue();
});
