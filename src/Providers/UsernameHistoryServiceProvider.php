<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Providers;

use Illuminate\Contracts\Events\Dispatcher;
use Simtabi\Laranail\Package\Tools\Package;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Events\MigrationStarted;
use Simtabi\Laranail\Package\Tools\Database\MigrationGuard;
use Simtabi\Laranail\UsernameHistory\Commands\PruneCommand;
use Simtabi\Laranail\Package\Tools\Database\GuardedOperation;
use Simtabi\Laranail\Package\Tools\Listeners\GuardMigrations;
use Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver;
use Simtabi\Laranail\UsernameHistory\Rules\UsernameNotReserved;
use Simtabi\Laranail\UsernameHistory\Tenancy\NullTenantResolver;
use Simtabi\Laranail\UsernameHistory\Rules\UsernameChangeAllowed;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameStateStore;
use Simtabi\Laranail\Package\Tools\Providers\PackageServiceProvider;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\UsernameHistory\Stores\EloquentUsernameHistoryStore;

class UsernameHistoryServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laranail/username-history')
            ->hasTranslations();
    }

    public function registeringPackage(): void
    {
        // The prefixed file with the flat org key, per the family pattern.
        $this->mergeConfigFrom($this->configPath(), 'laranail.username-history');

        // singletonIf throughout: an application (or another package) that bound its own
        // implementation wins regardless of provider order.
        $this->app->singletonIf(TenantResolver::class, function (): TenantResolver {
            $resolver = config('laranail.username-history.tenancy.resolver', NullTenantResolver::class);

            if (is_string($resolver) && class_exists($resolver)) {
                $instance = $this->app->make($resolver);

                if ($instance instanceof TenantResolver) {
                    return $instance;
                }
            }

            // A misconfigured resolver must not decide that every row is tenantless and silently
            // merge one tenant's reserved handles into another's: fall back to the shipped default,
            // which is what a non-tenant application gets anyway.
            return new NullTenantResolver;
        });

        $this->app->singletonIf(UsernameHistoryStore::class, EloquentUsernameHistoryStore::class);

        // The state capability resolves to whatever store is bound, so an application that bound
        // its own store keeps one object answering both contracts.
        $this->app->singletonIf(UsernameStateStore::class, function (): UsernameStateStore {
            $store = $this->app->make(UsernameHistoryStore::class);

            return $store instanceof UsernameStateStore ? $store : $this->app->make(EloquentUsernameHistoryStore::class);
        });
    }

    public function bootingPackage(): void
    {
        $this->loadMigrationsFrom($this->packagePath('database/migrations'));

        $this->registerMigrationGuard();
        $this->registerValidationBridge();

        if ($this->app->runningInConsole()) {
            $this->publishes(
                [$this->configPath() => config_path('laranail-username-history.php')],
                $this->package->getNamespacedPublishTag('config'),
            );

            $this->publishes(
                [$this->packagePath('database/migrations') => database_path('migrations')],
                $this->package->getNamespacedPublishTag('migrations'),
            );

            $this->commands([PruneCommand::class]);
        }
    }

    /**
     * Refuse a destructive migration step outside the environments that rebuild their schema.
     *
     * The rules live in `laranail/package-tools` and are shared with authkit and password-history,
     * so this supplies only what names this package in a refusal. The listener claims every
     * migration under this package's own directory, so the migrations carry no guard call.
     */
    private function registerMigrationGuard(): void
    {
        $this->app->make(Dispatcher::class)->listen(MigrationStarted::class, [new GuardMigrations(
            migrationsPath: $this->packagePath('database/migrations'),
            guard: static fn (GuardedOperation $operation): MigrationGuard => MigrationGuard::fromConfig(
                owner: 'laranail/username-history',
                configKey: 'laranail.username-history.guard',
                operation: $operation,
                envPrefix: 'LARANAIL_USERNAME_HISTORY',
            ),
            defaultConsequence: 'it drops username history that cannot be rebuilt from the schema',
        ), 'handle']);
    }

    /**
     * The one-way, guarded bridge: when laranail/validation is installed, its username() builder
     * node gains ->notReserved() and ->changeable(). The validator itself knows nothing of this
     * package.
     */
    private function registerValidationBridge(): void
    {
        $node = '\Simtabi\Laranail\Validation\Builder\Nodes\UsernameRule';

        if (! class_exists($node)) {
            return;
        }

        $node::macro('notReserved', fn (?Authenticatable $user = null): mixed => $this->rule(new UsernameNotReserved(user: $user)));
        $node::macro('changeable', fn (Authenticatable $user): mixed => $this->rule(new UsernameChangeAllowed(user: $user)));
    }

    private function configPath(): string
    {
        return $this->packagePath('config/laranail-username-history.php');
    }
}
