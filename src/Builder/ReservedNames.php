<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Builder;

use Closure;

/**
 * The names every profile reserves, resolved once. The provider decides where they come from (the
 * package config, and `laranail/validation`'s reserved list when that package is installed), so
 * this class holds no knowledge of either.
 */
final class ReservedNames
{
    /** @var list<string>|null */
    private ?array $names = null;

    /** @param Closure(): list<string> $resolve */
    public function __construct(private readonly Closure $resolve) {}

    /** @return list<string> */
    public function names(): array
    {
        return $this->names ??= ($this->resolve)();
    }
}
