<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Builder;

use Closure;
use InvalidArgumentException;
use Illuminate\Contracts\Config\Repository;

/**
 * Named profiles: the ones in `laranail.username.profiles`, plus any an application defines in code.
 * A profile is built once and then reused.
 */
final class ProfileRegistry
{
    /** @var array<string, UsernameProfile> */
    private array $built = [];

    /** @var array<string, Closure(UsernameBuilder): mixed> */
    private array $defined = [];

    public function __construct(
        private readonly Repository $config,
        private readonly ReservedNames $reserved,
    ) {}

    /**
     * Define a profile in code, which wins over a config entry of the same name:
     * `$registry->define('staff', fn (UsernameBuilder $b) => $b->length(2, 40))`.
     *
     * @param Closure(UsernameBuilder): mixed $callback receives a builder seeded from the profile's config entry, when it has one
     */
    public function define(string $name, Closure $callback): void
    {
        $this->defined[$name] = $callback;
        unset($this->built[$name]);
    }

    public function get(?string $name = null): UsernameProfile
    {
        $name ??= $this->defaultName();

        return $this->built[$name] ??= $this->build($name);
    }

    public function defaultName(): string
    {
        $name = $this->config->get('laranail.username.default_profile', 'default');

        return is_string($name) && $name !== '' ? $name : 'default';
    }

    private function build(string $name): UsernameProfile
    {
        $reserved = $this->config->get('laranail.username.profiles.' . $name . '.reserve_names', true) === false
            ? []
            : $this->reserved->names();

        $entry = $this->config->get('laranail.username.profiles.' . $name);

        if (isset($this->defined[$name])) {
            $builder = UsernameBuilder::fromArray($name, is_array($entry) ? $entry : [], $reserved);
            ($this->defined[$name])($builder);

            return $builder->build();
        }

        if (! is_array($entry)) {
            throw new InvalidArgumentException("There is no username profile named [{$name}].");
        }

        return UsernameBuilder::fromArray($name, $entry, $reserved)->build();
    }
}
