<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Providers;

use Random\Randomizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\RateLimiter;
use Simtabi\Laranail\Package\Tools\Package;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Styles\NameStyle;
use Simtabi\Laranail\Username\Support\Username;
use Illuminate\Database\Events\MigrationStarted;
use Simtabi\Laranail\Username\Styles\EmailStyle;
use Simtabi\Laranail\Username\Styles\WordsStyle;
use Simtabi\Laranail\Username\Styles\RandomStyle;
use Simtabi\Laranail\Username\Hooks\UsernameHooks;
use Simtabi\Laranail\Username\Styles\StyleRegistry;
use Simtabi\Laranail\Username\Builder\ReservedNames;
use Simtabi\Laranail\Username\Commands\CheckCommand;
use Simtabi\Laranail\Username\Commands\ClaimCommand;
use Simtabi\Laranail\Username\Commands\PruneCommand;
use Simtabi\Laranail\Username\Events\UsernameChanged;
use Simtabi\Laranail\Username\Builder\ProfileRegistry;
use Simtabi\Laranail\Username\Commands\ReleaseCommand;
use Simtabi\Laranail\Username\Commands\BackfillCommand;
use Simtabi\Laranail\Username\Contracts\TenantResolver;
use Simtabi\Laranail\Username\Contracts\UsernameClaims;
use Simtabi\Laranail\Username\Rules\UsernameNotReserved;
use Simtabi\Laranail\Username\Tenancy\NullTenantResolver;
use Simtabi\Laranail\Username\Rules\UsernameChangeAllowed;
use Simtabi\Laranail\Package\Tools\Database\MigrationGuard;
use Simtabi\Laranail\Username\Contracts\UsernameStateStore;
use Simtabi\Laranail\Username\Generation\UsernameGenerator;
use Simtabi\Laranail\Username\Claims\EloquentUsernameClaims;
use Simtabi\Laranail\Username\Commands\ImportAuthKitCommand;
use Simtabi\Laranail\Username\Events\UsernameChangeRequired;
use Simtabi\Laranail\Package\Tools\Database\GuardedOperation;
use Simtabi\Laranail\Package\Tools\Listeners\GuardMigrations;
use Simtabi\Laranail\Username\AuthKit\AuthKitUsernameHistory;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Listeners\AlertsOnUsernameEvents;
use Simtabi\Laranail\Username\Availability\UsernameAvailability;
use Simtabi\Laranail\Username\Stores\EloquentUsernameHistoryStore;
use Simtabi\Laranail\Package\Tools\Providers\PackageServiceProvider;
use Simtabi\Laranail\Username\AuthKit\ForwardAuthKitUsernameChanged;
use Simtabi\Laranail\Username\Http\Middleware\RequireUsernameChange;
use Simtabi\Laranail\Username\Http\Middleware\RedirectFormerUsername;
use Simtabi\Laranail\Username\Availability\EloquentUsernameAvailability;

class UsernameServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package
            ->name('laranail/username')
            ->hasTranslations()
            ->hasViews();
    }

    public function registeringPackage(): void
    {
        // The prefixed file with the flat org key, per the family pattern.
        $this->mergeConfigFrom($this->configPath(), 'laranail.username');

        // singletonIf throughout: an application (or another package) that bound its own
        // implementation wins regardless of provider order.
        $this->app->singletonIf(TenantResolver::class, function (): TenantResolver {
            $resolver = config('laranail.username.tenancy.resolver', NullTenantResolver::class);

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
        $this->app->singletonIf(UsernameClaims::class, EloquentUsernameClaims::class);

        $this->registerBuilderAndGeneration();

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
        $this->registerMiddlewareAlias();
        $this->registerAlerts();
        $this->registerRateLimiter();
        $this->registerApi();
        $this->registerAuthKitAdapter();

        if ($this->app->runningInConsole()) {
            $this->publishes(
                [$this->configPath() => config_path('laranail-username.php')],
                $this->package->getNamespacedPublishTag('config'),
            );

            $this->publishes(
                [$this->packagePath('database/migrations') => database_path('migrations')],
                $this->package->getNamespacedPublishTag('migrations'),
            );

            $this->commands([PruneCommand::class, CheckCommand::class, ReleaseCommand::class, ClaimCommand::class, BackfillCommand::class, ImportAuthKitCommand::class]);
        }
    }

    /**
     * Profiles, styles, availability, generation and hooks. All process-lifetime and stateless per
     * request: nothing here holds an account, a tenant or a request, so none is `scoped()`.
     */
    private function registerBuilderAndGeneration(): void
    {
        $this->app->singletonIf(ReservedNames::class, fn (): ReservedNames => new ReservedNames($this->reservedNames(...)));
        $this->app->singletonIf(ProfileRegistry::class);
        $this->app->singletonIf(UsernameHooks::class);
        $this->app->singletonIf(Randomizer::class, fn (): Randomizer => new Randomizer);
        $this->app->singletonIf(UsernameAvailability::class, EloquentUsernameAvailability::class);
        $this->app->singletonIf(UsernameGenerator::class);
        $this->app->singletonIf(UsernameManager::class);

        $this->app->singletonIf(StyleRegistry::class, function (): StyleRegistry {
            $styles = new StyleRegistry;
            $styles->extend('name', new NameStyle);
            $styles->extend('email', new EmailStyle);
            $styles->extend('words', new WordsStyle);
            $styles->extend('random', new RandomStyle);

            return $styles;
        });
    }

    /**
     * The names every profile reserves: the package config's list, plus `laranail/validation`'s when
     * that package is installed and the config opts in. Capability is detected here, once.
     *
     * @return list<string>
     */
    private function reservedNames(): array
    {
        $config = $this->app->make(Repository::class);
        $names = $config->get('laranail.username.reserved.names', []);
        $names = is_array($names) ? array_values(array_filter($names, is_string(...))) : [];

        $contract = 'Simtabi\\Laranail\\Validation\\Contracts\\ReservedUsernameList';

        if ($config->get('laranail.username.reserved.use_validation_list', true) === true && interface_exists($contract) && $this->app->bound($contract)) {
            $list = $this->app->make($contract);

            if (is_object($list) && method_exists($list, 'names')) {
                $names = [...$names, ...array_values(array_filter((array) $list->names(), is_string(...)))];
            }
        }

        return [...$names, ...$this->routeSegments($config)];
    }

    /**
     * The first path segment of every registered route, so `/billing` or `/pricing` cannot be
     * claimed as a profile address that the application's own route would then shadow or lose to.
     * Read when the names are first needed, which is after the routes are registered; a route
     * added later is not seen. A segment that is a parameter has no fixed name and is skipped.
     *
     * @return list<string>
     */
    private function routeSegments(Repository $config): array
    {
        if ($config->get('laranail.username.reserved.routes', true) !== true) {
            return [];
        }

        $except = $config->get('laranail.username.reserved.routes_except', []);
        $except = is_array($except) ? array_map(static fn (mixed $name): string => strtolower((string) (is_scalar($name) ? $name : '')), $except) : [];

        $segments = [];

        foreach ($this->app->make(Router::class)->getRoutes()->getRoutes() as $route) {
            $segment = strtolower(explode('/', ltrim($route->uri(), '/'), 2)[0]);

            if ($segment === '' || str_starts_with($segment, '{') || in_array($segment, $except, true)) {
                continue;
            }

            $segments[$segment] = $segment;
        }

        return array_values($segments);
    }

    /** `laranail-username-change` is the middleware alias, vendor-scoped so no bare name is claimed. */
    private function registerMiddlewareAlias(): void
    {
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('laranail-username-change', RequireUsernameChange::class);
        $router->aliasMiddleware('laranail-username-redirect', RedirectFormerUsername::class);
    }

    private function registerAlerts(): void
    {
        if ($this->app->make(Repository::class)->get('laranail.username.alerts.enabled', false) !== true) {
            return;
        }

        $events = $this->app->make(Dispatcher::class);
        $events->listen(UsernameChanged::class, [AlertsOnUsernameEvents::class, 'handleChanged']);
        $events->listen(UsernameChangeRequired::class, [AlertsOnUsernameEvents::class, 'handleRequired']);
    }

    /**
     * Put this package behind `laranail/authkit`'s username history, when asked and when authkit is
     * there. Capability is detected here, once; nothing else in the package looks for authkit.
     *
     * Off by default because switching moves where history lives: authkit's rows stay in its own
     * table and are not read afterwards. Bound while booting so it replaces authkit's own binding
     * whichever provider registered first.
     */
    private function registerAuthKitAdapter(): void
    {
        $contract = 'Simtabi\\Laranail\\AuthKit\\Contracts\\UsernameHistoryInterface';
        $event = 'Simtabi\\Laranail\\AuthKit\\Events\\UsernameChanged';

        if ($this->app->make(Repository::class)->get('laranail.username.authkit.adapter', false) !== true || ! interface_exists($contract)) {
            return;
        }

        $this->app->bind($contract, AuthKitUsernameHistory::class);
        $this->app->make(Dispatcher::class)->listen($event, [ForwardAuthKitUsernameChanged::class, 'handle']);
    }

    /**
     * The `laranail-username` limiter the guest routes sit behind: a budget per address, one per
     * signed-in account, and an optional total, so a sweep spread over many addresses still ends.
     */
    private function registerRateLimiter(): void
    {
        RateLimiter::for('laranail-username', function (Request $request): array {
            $limits = config('laranail.username.api.limits', []);
            $limits = is_array($limits) ? $limits : [];
            $per = static fn (string $key, int $default): int => is_int($limits[$key] ?? null) && $limits[$key] > 0 ? $limits[$key] : $default;

            $rules = [Limit::perMinute($per('per_ip', 20))->by('laranail-username:ip:' . $request->ip())];
            $user = $request->user();

            if ($user !== null) {
                $rules[] = Limit::perMinute($per('per_account', 60))->by('laranail-username:account:' . Username::text($user->getAuthIdentifier()));
            }

            if (is_int($limits['global'] ?? null) && $limits['global'] > 0) {
                $rules[] = Limit::perMinute($limits['global'])->by('laranail-username:all');
            }

            return $rules;
        });
    }

    private function registerApi(): void
    {
        $config = $this->app->make(Repository::class);

        if ($config->get('laranail.username.api.enabled', false) !== true) {
            return;
        }

        $prefix = $config->get('laranail.username.api.prefix', 'api/username');

        Route::prefix(is_string($prefix) ? $prefix : 'api/username')
            ->name('laranail-username.')
            ->group($this->packagePath('routes/api.php'));
    }

    /**
     * Refuse a destructive migration step outside the environments that rebuild their schema.
     *
     * The rules live in `laranail/package-tools` and are shared with authkit and the password package,
     * so this supplies only what names this package in a refusal. The listener claims every
     * migration under this package's own directory, so the migrations carry no guard call.
     */
    private function registerMigrationGuard(): void
    {
        $this->app->make(Dispatcher::class)->listen(MigrationStarted::class, [new GuardMigrations(
            migrationsPath: $this->packagePath('database/migrations'),
            guard: static fn (GuardedOperation $operation): MigrationGuard => MigrationGuard::fromConfig(
                owner: 'laranail/username',
                configKey: 'laranail.username.guard',
                operation: $operation,
                envPrefix: 'LARANAIL_USERNAME',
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
        return $this->packagePath('config/laranail-username.php');
    }
}
