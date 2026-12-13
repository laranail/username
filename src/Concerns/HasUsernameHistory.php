<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Concerns;

use LogicException;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Simtabi\Laranail\UsernameHistory\Support\Username;
use Simtabi\Laranail\UsernameHistory\Models\UsernameState;
use Simtabi\Laranail\UsernameHistory\Events\UsernameChanged;
use Simtabi\Laranail\UsernameHistory\Models\UsernameHistory;
use Simtabi\Laranail\UsernameHistory\Support\UsernameOrigin;
use Simtabi\Laranail\UsernameHistory\Support\UsernameRelease;
use Simtabi\Laranail\UsernameHistory\Support\UsernameSnapshot;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameStateStore;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\UsernameHistory\Exceptions\UsernameChangeRefused;

/**
 * For the User model, and the WHOLE integration: two relations, the change-tracking hooks, the
 * per-account username facts, and the deletion purge.
 *
 * Adding this trait is all a consumer does. No config edit, no `vendor:publish`, no column on their
 * own `users` table, no observer to register. A model that is not named `username` overrides
 * `usernameColumn()`; there is no config key restating it.
 *
 * **What tracks changes.** The model's own `created` and `updated` events: creating an account with
 * a username stamps when and how it was set, and saving a different one releases the old handle
 * into the archive and stamps the new. A query-builder update (`User::where(...)->update(...)`)
 * fires no model event and is therefore not seen; use `changeUsername()` or the store directly.
 * `changeUsername()` is the path that is also atomic with the column write, and the one that
 * enforces the cooldown and the reserve window.
 *
 * For an authenticatable model (`Illuminate\Contracts\Auth\Authenticatable`), which every user model
 * is: the stores are keyed on that contract.
 *
 * Because a morph cannot cascade, the deletion purge is here too: removing a user removes their
 * released usernames AND their state row, so nothing lingers past the account it belonged to.
 */
/**
 * @phpstan-require-extends Model
 *
 * @phpstan-require-implements Authenticatable
 */
trait HasUsernameHistory
{
    /** The origin the next save should record; set by `changeUsername()` and `withUsernameOrigin()`. */
    private ?UsernameOrigin $pendingUsernameOrigin = null;

    public static function bootHasUsernameHistory(): void
    {
        static::created(function (self $user): void {
            $username = $user->getAttribute($user->usernameColumn());

            if (! is_string($username) || trim($username) === '') {
                return;
            }

            // The first username: nothing outgoing, so nothing released, only the facts stamped.
            app(UsernameStateStore::class)->usernameChanged($user, null, $user->takePendingUsernameOrigin());
        });

        static::updated(function (self $user): void {
            $column = $user->usernameColumn();

            if (! $user->wasChanged($column)) {
                return;
            }

            $origin = $user->takePendingUsernameOrigin();
            $outgoing = $user->getOriginal($column);
            $incoming = $user->getAttribute($column);

            // A change of case or surrounding space is the same handle: nothing was released.
            if (is_string($outgoing) && is_string($incoming) && Username::normalise($outgoing) === Username::normalise($incoming)) {
                return;
            }

            $at = now()->toImmutable();

            app(UsernameStateStore::class)->usernameChanged($user, is_string($outgoing) ? $outgoing : null, $origin, $at);

            event(new UsernameChanged($user::class, $user->usernameAccountId(), $origin->value, $at->toIso8601String()));
        });

        static::deleted(function (self $user): void {
            // Soft deletes keep the account and therefore its history; only a real removal purges.
            if (method_exists($user, 'isForceDeleting') && ! $user->isForceDeleting()) {
                return;
            }

            app(UsernameHistoryStore::class)->forget($user);
            app(UsernameStateStore::class)->forgetState($user);
        });
    }

    /** The column holding the username. Override on a model that does not call it `username`. */
    public function usernameColumn(): string
    {
        return 'username';
    }

    /** @return MorphMany<UsernameHistory, $this> */
    public function usernameHistory(): MorphMany
    {
        return $this->morphMany(UsernameHistory::class, 'user');
    }

    /**
     * The per-account username facts. Eager-loadable with `with('usernameState')`.
     *
     * Prefer `usernameSnapshot()` for reading: it is never null, so no caller writes `?->`.
     *
     * @return MorphOne<UsernameState, $this>
     */
    public function usernameState(): MorphOne
    {
        return $this->morphOne(UsernameState::class, 'user');
    }

    /**
     * Record the origin of the next save, for the one that creates or changes the username through
     * ordinary Eloquent: `User::make([...])->withUsernameOrigin(UsernameOrigin::Generated)->save()`.
     */
    public function withUsernameOrigin(UsernameOrigin $origin): static
    {
        $this->pendingUsernameOrigin = $origin;

        return $this;
    }

    /**
     * Change the username atomically: refuse it when the cooldown or the reserve window says so,
     * then write the column and the history in one transaction. An `Admin` origin skips both
     * checks, because a moderation rename is not the holder choosing.
     *
     * Choosing the same handle with a different case writes the column and records nothing.
     *
     * @throws UsernameChangeRefused
     * @throws InvalidArgumentException when the username is empty
     */
    public function changeUsername(string $username, UsernameOrigin $origin = UsernameOrigin::Chosen): void
    {
        $username = trim($username);

        if ($username === '') {
            throw new InvalidArgumentException('A username cannot be empty.');
        }

        $current = $this->getAttribute($this->usernameColumn());
        $same = is_string($current) && Username::normalise($current) === Username::normalise($username);

        if (! $same && $origin !== UsernameOrigin::Admin) {
            $allowedAt = $this->usernameChangeAllowedAt();

            if ($allowedAt instanceof CarbonImmutable) {
                throw UsernameChangeRefused::tooSoon($allowedAt);
            }

            if (app(UsernameHistoryStore::class)->heldByAnother($username, $this)) {
                throw UsernameChangeRefused::reserved($username);
            }
        }

        $this->getConnection()->transaction(function () use ($username, $origin): void {
            $this->pendingUsernameOrigin = $origin;

            try {
                $this->forceFill([$this->usernameColumn() => $username])->save();
            } finally {
                $this->pendingUsernameOrigin = null;
            }
        });
    }

    /** Every per-account username fact, in one value. Never null. */
    public function usernameSnapshot(): UsernameSnapshot
    {
        return app(UsernameStateStore::class)->snapshot($this);
    }

    /** When the current username was set; null when nobody recorded it. */
    public function usernameSetAt(): ?CarbonImmutable
    {
        return $this->usernameSnapshot()->setAt;
    }

    /** Whether the holder chose the current username, as opposed to it being assigned. */
    public function hasChosenUsername(): bool
    {
        return $this->usernameSnapshot()->chosen();
    }

    /** The earliest moment the holder may choose another username; null when they may now. */
    public function usernameChangeAllowedAt(): ?CarbonImmutable
    {
        return $this->usernameSnapshot()->changeAllowedAt;
    }

    /** @return bool true when this call flagged it, false when it was already flagged */
    public function requireUsernameChange(string $reason): bool
    {
        return app(UsernameStateStore::class)->requireChange($this, $reason);
    }

    public function clearUsernameChangeRequirement(): void
    {
        app(UsernameStateStore::class)->clearChangeRequirement($this);
    }

    public function usernameChangeRequired(): bool
    {
        return $this->usernameSnapshot()->changeRequired();
    }

    /**
     * The usernames this account has stopped using, newest first.
     *
     * @return list<UsernameRelease>
     */
    public function previousUsernames(int $limit = 5): array
    {
        return app(UsernameHistoryStore::class)->releases($this, $limit);
    }

    /**
     * When this account's username changed, newest first.
     *
     * @return list<CarbonImmutable>
     */
    public function usernameChangedAt(int $limit = 5): array
    {
        return array_map(
            static fn (UsernameRelease $release): CarbonImmutable => $release->releasedAt,
            $this->previousUsernames($limit),
        );
    }

    /** Whether this account holds the username now or ever released it. Read through the relation. */
    public function hasHeldUsername(string $username): bool
    {
        $normalised = Username::normalise($username);
        $current = $this->getAttribute($this->usernameColumn());

        if (is_string($current) && Username::normalise($current) === $normalised) {
            return true;
        }

        return $this->usernameHistory()->where('username', $normalised)->exists();
    }

    /** Trim to keep-N, leaving anything still inside the reserve window; returns rows removed. */
    public function pruneUsernameHistory(?int $keep = null): int
    {
        $configured = config('laranail.username-history.keep', 10);

        return app(UsernameHistoryStore::class)->prune($this, $keep ?? (is_int($configured) ? $configured : 10));
    }

    /**
     * The account's identifier as the string events carry. An identifier that is neither an integer
     * nor a string cannot name an account in an event, so it fails here rather than as `Object`.
     */
    private function usernameAccountId(): string
    {
        $id = $this->getAuthIdentifier();

        if (! is_int($id) && ! is_string($id)) {
            throw new LogicException(static::class . ' has an authentication identifier that is neither an integer nor a string.');
        }

        return (string) $id;
    }

    /** Read and clear the pending origin, so one save's origin never leaks into the next. */
    private function takePendingUsernameOrigin(): UsernameOrigin
    {
        $origin = $this->pendingUsernameOrigin ?? UsernameOrigin::Chosen;
        $this->pendingUsernameOrigin = null;

        return $origin;
    }
}
