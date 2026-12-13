<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * An account changed its username, and the change is committed.
 *
 * Carries neither the account object nor the handles: a listener that logged the old and new
 * values would rebuild, in the application's own log, the record this package keeps in one bounded
 * place with a reserve window on it. The account is named by model class and identifier, so a
 * listener loads exactly what it needs: `$user->previousUsernames(1)` for the old handle.
 *
 * `ShouldDispatchAfterCommit` so a queued listener never runs before the change it reports is
 * visible, whatever transaction the change was written in. `changedAt` is ISO 8601 because a
 * listener that queues cannot rely on "now" being the same when it runs.
 */
final readonly class UsernameChanged implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $userType,
        public string $userId,
        public string $origin,
        public string $changedAt,
    ) {}
}
