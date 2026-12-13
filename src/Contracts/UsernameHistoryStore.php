<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\UsernameHistory\Support\UsernameRelease;

/**
 * The injectable seam between the rules and wherever released usernames live. An application with
 * an existing table, a different schema or an external identity service implements this instead of
 * adopting the shipped model; the rules, the trait and the prune command speak only this contract.
 *
 * Every username crossing this boundary is already normalised by the caller's choice of
 * `Username::normalise()`; an implementation compares and stores what it is given and must not
 * apply a looser comparison, or the reserve window and the case-only check disagree.
 *
 * A username is not a secret, so unlike a password history these values are kept in clear: the
 * question asked of them ("did somebody else release this recently?") is about the handle itself.
 */
interface UsernameHistoryStore
{
    /**
     * The account's most recently released usernames, newest first, at most $limit.
     *
     * @return list<UsernameRelease>
     */
    public function releases(Authenticatable $user, int $limit): array;

    /**
     * Archive a username the account has just stopped using. A no-op for an empty value and for the
     * value already newest in the archive, so a double submit records one release.
     */
    public function record(Authenticatable $user, string $username): void;

    /**
     * Trim the account's archive to the newest $keep releases, never removing one still inside the
     * reserve window: pruning must not release a handle early. Returns rows removed.
     */
    public function prune(Authenticatable $user, int $keep): int;

    /** Remove the account's whole archive, as the account's deletion does. Returns rows removed. */
    public function forget(Authenticatable $user): int;

    /**
     * Whether an account other than $user released this username inside the reserve window.
     *
     * $user is null for a registration, where nobody has an earlier handle to take back. False when
     * `reserve_days` is zero, and false for a handle $user released itself: taking your own old name
     * back is not impersonation.
     */
    public function heldByAnother(string $username, ?Authenticatable $user = null): bool;
}
