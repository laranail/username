<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Support\UsernameSnapshot;
use Simtabi\Laranail\Username\Support\UsernameChangeContext;

/**
 * The per-account username facts: when the current username was set, where it came from, whether a
 * change has been forced, and when the holder may choose another.
 *
 * Kept apart from `UsernameHistoryStore` because it has a different cardinality (one row per
 * account against many) and a different owner of the same-named `set_at`.
 */
interface UsernameStateStore
{
    /** Never null: an account with no row gets `UsernameSnapshot::empty()`. */
    public function snapshot(Authenticatable $user): UsernameSnapshot;

    /**
     * Record a username change as one atomic operation: archive the outgoing username carrying the
     * `set_at` and `origin` of the handle it was, stamp the state row with the new values, clear any
     * forced-change flag, and prune to keep-N, in one transaction.
     *
     * @param ?string $outgoing the username that has just stopped being current; null for a first one
     * @param ?UsernameChangeContext $context the incoming handle, who changed it and why; without the
     *                                        incoming handle the state row keeps no lookalike skeleton
     */
    public function usernameChanged(
        Authenticatable $user,
        ?string $outgoing,
        UsernameOrigin $origin = UsernameOrigin::Chosen,
        ?CarbonImmutable $at = null,
        ?UsernameChangeContext $context = null,
    ): void;

    /** @return bool true when this call flagged it, false when it was already flagged */
    public function requireChange(Authenticatable $user, string $reason): bool;

    public function clearChangeRequirement(Authenticatable $user): void;

    /** The deletion purge: remove this account's state row. Returns rows removed. */
    public function forgetState(Authenticatable $user): int;
}
