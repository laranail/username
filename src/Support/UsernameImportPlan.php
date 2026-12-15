<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Support;

use Carbon\CarbonImmutable;

/**
 * What importing one account's releases would change, worked out before anything is written so a
 * dry run and a real run report the same numbers.
 *
 * `write` holds the releases not yet archived, once each. `present` counts the ones that were
 * already archived or repeated in the input. `stateSetAt` is the instant to stamp on a state row
 * the account does not yet have (when its current handle was chosen: the source's own instant, else the newest release), or
 * null when the account already has a state row or there was nothing to import.
 */
final readonly class UsernameImportPlan
{
    /** @param list<UsernameRelease> $write */
    public function __construct(
        public array $write,
        public int $present,
        public ?CarbonImmutable $stateSetAt,
    ) {}
}
