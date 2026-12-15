<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\UsernameRelease;
use Simtabi\Laranail\Username\Support\UsernameImportPlan;

/**
 * Bulk-load releases that happened elsewhere, keeping their original instants.
 *
 * A capability, discovered with `instanceof`, so a store written without it keeps working.
 * `UsernameHistoryStore::record()` stamps now(), which is right for a change happening now and
 * wrong for a release that happened last year: importing through it would restart every reserve
 * window and every cooldown.
 */
interface UsernameHistoryImport
{
    /**
     * Read-only: what importing these releases would write for this account. A release already
     * archived (same handle, same instant) or repeated in the input is counted, not planned.
     *
     * @param list<UsernameRelease> $releases normalised handles, oldest first
     * @param ?CarbonImmutable $chosenAt when the current handle was chosen, if the source knows it;
     *                                   without it the newest release stands in
     */
    public function planImport(Authenticatable $user, array $releases, ?CarbonImmutable $chosenAt = null): UsernameImportPlan;

    /**
     * Write a plan from `planImport()` as one transaction: the releases, and the state row when the
     * plan carries one, never replacing a state row that exists. Prunes nothing.
     */
    public function applyImport(Authenticatable $user, UsernameImportPlan $plan): void;
}
