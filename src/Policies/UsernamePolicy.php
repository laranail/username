<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use Simtabi\Laranail\Username\Support\Violation;

/**
 * One rule a username must satisfy. A policy is pure: it sees the candidate in its stored form and
 * nothing else, so it needs no account, no database and no clock. Whether a handle is taken or
 * reserved is availability's question, not a policy's.
 */
interface UsernamePolicy
{
    /** @return list<Violation> empty when the candidate passes */
    public function check(string $username): array;
}
