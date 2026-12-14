<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests;

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Orchestra\Testbench\TestCase as Orchestra;
use Simtabi\Laranail\Username\Tests\Fixtures\User;
use Simtabi\Laranail\Username\Providers\UsernameServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        // A real database persists between tests; sqlite `:memory:` does not. Without this the
        // second test to run on mysql or pgsql fails on `users` already existing, and the rollback
        // case leaves the package's own tables dropped for whatever runs next.
        //
        // This drops EVERY table on the configured connection, which is why the connection must be
        // a disposable test database and never a development one.
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email');
            $table->string('username')->nullable();
            $table->string('password')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // A second authenticatable model whose column is not called `username`, sharing the
        // package's tables with `users` through the morph.
        Schema::create('members', function (Blueprint $table): void {
            $table->id();
            $table->string('handle')->nullable();
            $table->timestamps();
        });

        $this->artisan('migrate')->run();
    }

    /**
     * The driver the suite is running on: sqlite unless DB_CONNECTION says otherwise.
     *
     * CI's migration job sets it to mysql or pgsql against a service container. `MigrationsTest`
     * asserts the live PDO driver matches, so a leg whose env var failed to reach PHP fails instead
     * of quietly re-running the sqlite suite.
     */
    public static function targetDriver(): string
    {
        $driver = getenv('DB_CONNECTION');

        return is_string($driver) && $driver !== '' ? $driver : 'sqlite';
    }

    protected function getPackageProviders($app): array
    {
        return [UsernameServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', $this->connectionConfig());
        // The package reads the application's own user model from the framework's auth config.
        $app['config']->set('auth.providers.users.model', User::class);
        // The framework defaults both to `database`, whose tables this suite never migrates. sqlite
        // hid that; a real server does not.
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('cache.default', 'array');
        // The API and the alerts are off by default; the suite turns them on so their routes and
        // listeners exist. A test asserts the shipped defaults separately.
        $app['config']->set('laranail.username.api.enabled', true);
        $app['config']->set('laranail.username.alerts.enabled', true);
        // No channel by default: the suite has no mail transport or notifications table. The
        // alert tests fake the dispatcher and name a channel.
        $app['config']->set('laranail.username.alerts.channels', []);
    }

    /**
     * @return array<string, mixed>
     */
    private function connectionConfig(): array
    {
        return match (self::targetDriver()) {
            'mysql' => [
                'driver'    => 'mysql',
                'host'      => getenv('DB_HOST') ?: '127.0.0.1',
                'port'      => getenv('DB_PORT') ?: '3306',
                'database'  => getenv('DB_DATABASE') ?: 'username_history',
                'username'  => getenv('DB_USERNAME') ?: 'root',
                'password'  => getenv('DB_PASSWORD') ?: '',
                'charset'   => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
            ],
            'pgsql' => [
                'driver'   => 'pgsql',
                'host'     => getenv('DB_HOST') ?: '127.0.0.1',
                'port'     => getenv('DB_PORT') ?: '5432',
                'database' => getenv('DB_DATABASE') ?: 'username_history',
                'username' => getenv('DB_USERNAME') ?: 'postgres',
                'password' => getenv('DB_PASSWORD') ?: '',
                'charset'  => 'utf8',
            ],
            default => [
                'driver'   => 'sqlite',
                'database' => ':memory:',
            ],
        };
    }
}
