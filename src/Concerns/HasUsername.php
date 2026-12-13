<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Concerns;

use LogicException;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Models\UsernameState;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Simtabi\Laranail\Username\Events\UsernameChanged;
use Simtabi\Laranail\Username\Models\UsernameHistory;
use Simtabi\Laranail\Username\Support\UsernameChange;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Support\UsernameRelease;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;
use Simtabi\Laranail\Username\Support\UsernameSnapshot;
use Simtabi\Laranail\Username\Availability\Availability;
use Simtabi\Laranail\Username\Generation\GenerationInput;
use Simtabi\Laranail\Username\Contracts\UsernameStateStore;
use Simtabi\Laranail\Username\Events\UsernameChangeRequired;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Exceptions\UsernameChangeRefused;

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
 * @phpstan-require-implements UsernameHolder
 */
trait HasUsername
{
    /** The origin the next save should record; set by `changeUsername()` and `withUsernameOrigin()`. */
    private ?UsernameOrigin $pendingUsernameOrigin = null;

    public static function bootHasUsername(): void
    {
        // The trait supplies every method; the interface is what lets the availability check, the
        // alerts and the API name them. Failing at boot beats a LogicException at the first change.
        if (! in_array(UsernameHolder::class, class_implements(static::class) ?: [], true)) {
            throw new LogicException(static::class . ' uses HasUsername, so it must also implement ' . UsernameHolder::class . '.');
        }

        static::creating(function (self $user): void {
            $username = $user->getAttribute($user->usernameColumn());

            if ((is_string($username) && trim($username) !== '') || ! $user->generatesUsername()) {
                return;
            }

            $user->setAttribute(
                $user->usernameColumn(),
                app(UsernameManager::class)->generate($user->usernameSeed(), $user->usernameProfile(), $user->usernameStyle(), $user),
            );
            $user->pendingUsernameOrigin = UsernameOrigin::Generated;
        });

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

    /** The name of the profile (`laranail.username.profiles`) this model's usernames must satisfy. Null is the default one. */
    public function usernameProfile(): ?string
    {
        return null;
    }

    /** The generation style for this model, or null for the profile's own. */
    public function usernameStyle(): ?string
    {
        return null;
    }

    /** Whether an account created with no username is given a generated one. Off unless config turns it on. */
    public function generatesUsername(): bool
    {
        return config('laranail.username.generation.on_create', false) === true;
    }

    /** What generation builds from: the `name` and `email` attributes by default. Override for other columns. */
    public function usernameSeed(): GenerationInput
    {
        $name = $this->getAttribute('name');
        $email = $this->getAttribute('email');

        return new GenerationInput(
            is_string($name) ? $name : null,
            is_string($email) ? $email : null,
        );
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
     * Change the username atomically. Unless the origin is `Admin`, the change is refused when the
     * profile's policies fail it, the cooldown has not elapsed, or another account released the
     * handle inside the reserve window; a live holder refuses it for every origin. Registered
     * before-change hooks run once those checks pass and may veto; after-change hooks run once the
     * write is committed. The column and the history are written in one transaction.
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

        $manager = app(UsernameManager::class);
        $current = $this->getAttribute($this->usernameColumn());
        $same = is_string($current) && Username::normalise($current) === Username::normalise($username);

        if (! $same) {
            $check = $manager->check($username, $this, $this->usernameProfile());

            if ($check->availability === Availability::Taken) {
                throw UsernameChangeRefused::taken($username);
            }

            if ($origin !== UsernameOrigin::Admin) {
                if ($check->violations !== []) {
                    throw UsernameChangeRefused::invalid($username, $check->violations);
                }

                $allowedAt = $this->usernameChangeAllowedAt();

                if ($allowedAt instanceof CarbonImmutable) {
                    throw UsernameChangeRefused::tooSoon($allowedAt);
                }

                if ($check->availability === Availability::Reserved) {
                    throw UsernameChangeRefused::reserved($username);
                }
            }
        }

        $change = new UsernameChange($this, is_string($current) ? $current : null, $username, $origin);

        if (! $manager->hooks()->runBefore($change)) {
            throw UsernameChangeRefused::vetoed($username);
        }

        $this->getConnection()->transaction(function () use ($username, $origin): void {
            $this->pendingUsernameOrigin = $origin;

            try {
                $this->forceFill([$this->usernameColumn() => $username])->save();
            } finally {
                $this->pendingUsernameOrigin = null;
            }
        });

        $manager->hooks()->runAfter($change);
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
        $flagged = app(UsernameStateStore::class)->requireChange($this, $reason);

        if ($flagged) {
            event(new UsernameChangeRequired($this::class, $this->usernameAccountId()));
        }

        return $flagged;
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
        $configured = config('laranail.username.keep', 10);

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
