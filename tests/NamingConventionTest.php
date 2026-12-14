<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;

/**
 * The org naming guard, read from the LIVE registries — never by grepping
 * the provider. Registries are flat maps; a bare name is a silent
 * collision waiting for a sibling package.
 */
it('registers only org-namespaced Artisan commands', function (): void {
    $ours = array_filter(
        array_keys(Artisan::all()),
        static fn (string $name): bool => str_contains($name, 'username'),
    );

    expect($ours)->not->toBeEmpty()
        ->and($ours)->toContain('laranail::username.prune');

    foreach ($ours as $name) {
        expect($name)->toStartWith('laranail::username.');
    }
});

it('reads configuration only from the flat org key', function (): void {
    expect(config('laranail.username'))->toBeArray()
        ->and(config('username'))->toBeNull();
});

it('resolves translations only under the vendored namespace', function (): void {
    $namespaced = 'laranail/username::messages.reserved';
    $bare = 'username::messages.reserved';

    expect(trans($namespaced))->not->toBe($namespaced)
        ->and(trans($bare))->toBe($bare);
});

it('namespaces its publish tags', function (): void {
    // Read the raw registry: publishableGroups() proved empty under
    // testbench while the groups were demonstrably registered.
    $reflection = new ReflectionClass(ServiceProvider::class);
    $groups = array_keys($reflection->getProperty('publishGroups')->getValue());
    $ours = array_filter($groups, fn (int|string $tag): bool => str_contains((string) $tag, 'username'));

    expect($ours)->not->toBeEmpty();

    foreach ($ours as $tag) {
        expect((string) $tag)->toStartWith('laranail::username');
    }
});

it('claims only a vendor-scoped middleware alias', function (): void {
    $aliases = array_keys(app('router')->getMiddleware());
    $ours = array_filter($aliases, static fn (string $alias): bool => str_contains($alias, 'username'));

    expect(array_values($ours))->toBe(['laranail-username-change', 'laranail-username-redirect']);
});

it('resolves its translation groups under the vendored namespace', function (): void {
    foreach (['messages.reserved', 'policy.length_min', 'alerts.changed_subject'] as $key) {
        expect(trans('laranail/username::' . $key))->not->toBe('laranail/username::' . $key);
    }
});
