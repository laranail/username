<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may hold a reserved name. A reserved name (`admin`, a brand) is refused to everyone; a claim
 * lets one account, approved by an administrator, hold it anyway. An account with no claim sees
 * no change.
 *
 * A claim lifts the reserved-word refusal and nothing else: the length, characters and blocked-term
 * policies still apply, and a handle another account holds is still taken.
 */
interface UsernameClaims
{
    public function grant(Authenticatable $user, string $username, ?string $reason = null): void;

    /** @return int claims removed */
    public function revoke(Authenticatable $user, string $username): int;

    public function holds(Authenticatable $user, string $username): bool;
}
