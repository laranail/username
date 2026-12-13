<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\AuthKit;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Support\UsernameRelease;
use Simtabi\Laranail\Username\Rules\UsernameNotReserved;
use Simtabi\Laranail\Username\Contracts\UsernameStateStore;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\AuthKit\Contracts\UsernameHistoryInterface;

/**
 * `laranail/authkit`'s username history, answered by this package's stores.
 *
 * Bound in place of authkit's own service only when `laranail.username.authkit.adapter` is on and
 * authkit is installed (see `UsernameServiceProvider`). Nothing here is reached otherwise, so the
 * class naming an interface this package does not require is never autoloaded.
 *
 * **`laranail.authkit.usernames.history` still gates it**, as it gates authkit's own: off, the rule
 * is null, nothing is archived or reserved and the timeline is null. The cooldown does not depend
 * on it, so `remember()` still stamps the state row with history off, archiving nothing.
 *
 * **Origin.** authkit keeps none, and its only writer of a username is the holder editing their
 * own profile, so everything reaching `remember()` is `Chosen`.
 *
 * **Settings.** `reserve_days`, `keep` and `change_every_days` are this package's
 * (`laranail.username.*`); authkit's keys of the same names are not read once the adapter is bound.
 */
final readonly class AuthKitUsernameHistory implements UsernameHistoryInterface
{
    /** The most releases a timeline reports, as authkit's own service bounds it. */
    private const int MOST_CHANGES = 100;

    public function __construct(
        private Repository $config,
        private UsernameHistoryStore $releases,
        private UsernameStateStore $state,
    ) {}

    public function rule(Authenticatable $user): ?ValidationRule
    {
        return $this->enabled() ? new UsernameNotReserved($user) : null;
    }

    public function heldByAnother(string $username, Authenticatable $user): bool
    {
        return $this->enabled() && $this->releases->heldByAnother($username, $user);
    }

    public function remember(Authenticatable $user, string $username): void
    {
        // With history off the handle is not archived (`null` outgoing), but the state row is still
        // stamped: authkit's cooldown works with history off, so the moment of choosing must be kept.
        $this->state->usernameChanged($user, $this->enabled() ? $username : null, UsernameOrigin::Chosen);
    }

    public function changedAt(Authenticatable $user): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        return array_map(
            static fn (UsernameRelease $release): CarbonImmutable => $release->releasedAt,
            $this->releases->releases($user, self::MOST_CHANGES),
        );
    }

    public function changeAllowedAt(Authenticatable $user): ?CarbonImmutable
    {
        return $this->state->snapshot($user)->changeAllowedAt;
    }

    public function forget(Authenticatable $user): void
    {
        // Not gated: turning history off must not strand what it wrote.
        $this->releases->forget($user);
        $this->state->forgetState($user);
    }

    private function enabled(): bool
    {
        return $this->config->get('laranail.authkit.usernames.history', false) === true;
    }
}
