<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/** What a before or after hook is told about a change in flight. `from` is null for a first username. */
final readonly class UsernameChange
{
    public function __construct(
        public Authenticatable $account,
        public ?string $from,
        public string $to,
        public UsernameOrigin $origin,
    ) {}
}
