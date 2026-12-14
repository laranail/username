<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Contracts;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Availability\Availability;

/**
 * What a store offers beyond exact-handle bookkeeping: lookalike detection, holds that outlive the
 * ordinary window, and an administrator freeing a handle. A capability, not part of
 * `UsernameHistoryStore`, so a custom store written before it keeps working and simply gets no
 * lookalike protection; the availability check asks with `instanceof`.
 */
interface UsernameReservations
{
    /**
     * Whether another account holds, or recently released, a handle with this skeleton
     * (`Confusables::skeleton()`): `Taken` for a live one, `Reserved` for a released one, null for
     * neither. $user's own handles never count against them, and tenancy applies as for an exact
     * handle.
     */
    public function confusableWith(string $skeleton, ?Authenticatable $user = null): ?Availability;

    /**
     * Keep an account's handles reserved until $until, as its deletion asks: every release it made,
     * and $current, the handle it held at the end. Extends the ordinary window, never shortens it.
     */
    public function holdAccount(Authenticatable $user, ?string $current, DateTimeInterface $until): void;

    /**
     * Remove holds whose date has passed and whose ordinary window has too. Returns rows removed.
     */
    public function sweepExpiredHolds(): int;

    /** An administrator freeing a handle: remove every release of it, so it is available at once. Returns rows removed. */
    public function freeHandle(string $username): int;
}
