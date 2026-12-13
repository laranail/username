<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Support;

use Carbon\CarbonImmutable;

/**
 * One username an account has stopped using: set at `setAt` with origin `origin`, released at
 * `releasedAt`. `setAt` and `origin` are null for a handle that was current before anything
 * recorded it. `username` is normalised (see `Username::normalise()`).
 */
final readonly class UsernameRelease
{
    public function __construct(
        public string $username,
        public CarbonImmutable $releasedAt,
        public ?CarbonImmutable $setAt = null,
        public ?UsernameOrigin $origin = null,
    ) {}
}
