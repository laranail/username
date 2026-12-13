<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Events\MigrationStarted;
use Simtabi\Laranail\Package\Tools\Attributes\Destructive;
use Simtabi\Laranail\Package\Tools\Exceptions\MigrationRefused;

/**
 * Guard 10, through the shared migration guard. These down() methods drop every released username
 * and clear every forced-change flag; the schema comes back on the next migrate and the rows do
 * not, so a handle that was reserved becomes available again and an account flagged for a rename
 * silently stops being asked to change it.
 *
 * The migrations carry no guard call. The package registers one listener, and these tests go through
 * the migrator's own event, so they hold whatever the registration code looks like.
 */

/** @return list<array{0: string, 1: Migration}> */
function ownedMigrations(): array
{
    $found = [];

    foreach ((array) glob(__DIR__ . '/../database/migrations/*.php') as $file) {
        $migration = require $file;

        // `require` answers mixed; narrow it to the framework's own base here rather than losing
        // the type at every call site, where `down()` would be a call on a bare object.
        if ($migration instanceof Migration) {
            $found[] = [basename((string) $file), $migration];
        }
    }

    // Non-vacuity: both migrations destroy something on rollback. A glob that stopped
    // matching fails here rather than reporting clean.
    expect($found)->toHaveCount(2);

    return $found;
}

it('marks every migration the package ships as destructive, with what it destroys', function (): void {
    foreach (ownedMigrations() as [$name, $migration]) {
        $attributes = new ReflectionClass($migration)->getAttributes(Destructive::class);

        expect($attributes)->toHaveCount(1, $name . ' carries no #[Destructive]');

        $consequence = $attributes[0]->newInstance()->consequence;

        // A refusal reads "...because <consequence>"; an empty one would say nothing at the moment
        // the message is the entire value of the guard.
        expect($consequence)->toBeString()->not->toBeEmpty($name . ' names no consequence');
    }
});

it('refuses every destructive rollback outside the environments that rebuild their schema', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');

    foreach (ownedMigrations() as [$name, $migration]) {
        // Through the migrator's own event, which is what `migrate:rollback` fires before down().
        $fire = static function () use ($migration, $name): bool {
            app('events')->dispatch(new MigrationStarted($migration, 'down', pathinfo($name, PATHINFO_FILENAME)));

            return true;
        };

        expect($fire)->toThrow(MigrationRefused::class, 'refuses to', $name . ' rolled back in production');
    }
});

it('refuses a real rollback and leaves every table in place', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');

    $rollback = static function (): bool {
        Artisan::call('migrate:rollback', ['--force' => true]);

        return true;
    };

    expect($rollback)->toThrow(MigrationRefused::class)
        // The refusal happens before anything is dropped, which is the point of guarding the event.
        ->and(Schema::hasTable('username_histories'))->toBeTrue()
        ->and(Schema::hasTable('username_states'))->toBeTrue();
});

it('says what it refused, where, and how to allow it', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');

    [$name, $migration] = ownedMigrations()[0];

    $fire = static function () use ($migration, $name): bool {
        app('events')->dispatch(new MigrationStarted($migration, 'down', pathinfo($name, PATHINFO_FILENAME)));

        return true;
    };

    expect($fire)->toThrow(MigrationRefused::class, 'laranail/username-history')
        ->and($fire)->toThrow(MigrationRefused::class, pathinfo($name, PATHINFO_FILENAME))
        ->and($fire)->toThrow(MigrationRefused::class, 'production')
        // The variable operators already set, unchanged by the move to the shared guard.
        ->and($fire)->toThrow(MigrationRefused::class, 'LARANAIL_USERNAME_HISTORY_ROLLBACK_ALLOWED');
});

it('lets an operator who means it through, from configuration rather than the environment file', function (): void {
    app()->detectEnvironment(static fn (): string => 'production');

    // config(), not env(): `config:cache` is routine on exactly these servers, and env() reads
    // null once the configuration is cached -- which would shut the hatch when it is needed.
    config()->set('laranail.username-history.guard.rollback.allowed', true);

    expect(getenv('LARANAIL_USERNAME_HISTORY_ROLLBACK_ALLOWED'))->toBeFalse();

    // And the rollback really does proceed, rather than merely not throwing.
    Artisan::call('migrate:rollback', ['--force' => true]);

    expect(Schema::hasTable('username_states'))->toBeFalse()
        ->and(Schema::hasTable('username_histories'))->toBeFalse();
});

it('never permits a shared environment by default', function (): void {
    // staging is not production but holds data nobody can rebuild, so the defaults must not name it.
    app()->detectEnvironment(static fn (): string => 'staging');

    [$name, $migration] = ownedMigrations()[0];

    $fire = static function () use ($migration, $name): bool {
        app('events')->dispatch(new MigrationStarted($migration, 'down', pathinfo($name, PATHINFO_FILENAME)));

        return true;
    };

    expect($fire)->toThrow(MigrationRefused::class, 'staging');
});

it('allows a rollback in the environments that rebuild their schema, this suite included', function (): void {
    // The suite rolls back on every run, so a guard refusing in `testing` would stop the package
    // being testable at all.
    foreach (['local', 'development', 'dev', 'testing'] as $environment) {
        app()->detectEnvironment(static fn (): string => $environment);

        foreach (ownedMigrations() as [$name, $migration]) {
            app('events')->dispatch(new MigrationStarted($migration, 'down', pathinfo($name, PATHINFO_FILENAME)));
        }

        // Reaching here means nothing threw; the control is the refusals in the tests above.
        expect(true)->toBeTrue();
    }
});

it('does not guard the forward direction unless asked', function (): void {
    // A destructive up() is an ordinary part of a reviewed deploy, so a production migrate proceeds.
    app()->detectEnvironment(static fn (): string => 'production');

    foreach (ownedMigrations() as [$name, $migration]) {
        app('events')->dispatch(new MigrationStarted($migration, 'up', pathinfo($name, PATHINFO_FILENAME)));
    }

    expect(true)->toBeTrue();
});

it('has no migration calling a guard of its own any more', function (): void {
    $files = (array) glob(__DIR__ . '/../database/migrations/*.php');

    // Assert the size of what was inspected: a glob that stopped matching would report a clean tree.
    expect(count($files))->toBeGreaterThanOrEqual(2);

    $calling = array_values(array_filter(
        array_map(strval(...), $files),
        static fn (string $file): bool => str_contains((string) file_get_contents($file), 'RollbackGuard'),
    ));

    expect($calling)->toBe([]);
});
