<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Stores;

use DateTimeInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\UsernameHistory\Support\Username;
use Simtabi\Laranail\UsernameHistory\Models\UsernameState;
use Simtabi\Laranail\UsernameHistory\Models\UsernameHistory;
use Simtabi\Laranail\UsernameHistory\Support\UsernameOrigin;
use Simtabi\Laranail\UsernameHistory\Support\UsernameRelease;
use Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver;
use Simtabi\Laranail\UsernameHistory\Support\UsernameSnapshot;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameStateStore;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryTenancy;

/**
 * The default store over the shipped models. `record()` prunes inline to keep-N, so an application
 * that never schedules the command still gets the bound.
 *
 * **Which queries read `tenant_id`, and which never do.** Every query about an account's own rows
 * stays keyed on `(user_type, user_id)` and must not filter on the tenant: filtering would break
 * the deletion purge and the prune sweep for any row written under a tenancy context that is not
 * the active one. Two methods read the column: `forgetTenant()`, a deletion by tenant, and
 * `heldByAnother()`, which asks about OTHER accounts' rows and must stay inside the asker's tenant,
 * because the same handle in two tenants belongs to two people.
 */
final class EloquentUsernameHistoryStore implements UsernameHistoryStore, UsernameHistoryTenancy, UsernameStateStore
{
    public function __construct(private readonly TenantResolver $tenants) {}

    public function releases(Authenticatable $user, int $limit): array
    {
        if ($limit < 1) {
            return [];
        }

        $releases = [];

        foreach ($this->query($user)->orderByDesc('released_at')->orderByDesc('id')->limit($limit)->get() as $row) {
            $releasedAt = $this->time($row->getAttribute('released_at'));
            $username = $row->getAttribute('username');

            if ($releasedAt instanceof CarbonImmutable && is_string($username)) {
                $releases[] = new UsernameRelease(
                    username: $username,
                    releasedAt: $releasedAt,
                    setAt: $this->time($row->getAttribute('set_at')),
                    origin: UsernameOrigin::tryParse($row->getAttribute('origin')),
                );
            }
        }

        return $releases;
    }

    public function record(Authenticatable $user, string $username): void
    {
        $username = Username::normalise($username);

        if ($username === '') {
            return;
        }

        // A double submit, or an observer racing an explicit call, releases the same handle twice
        // in a row. A handle cannot legitimately be released twice without being held in between.
        $newest = $this->query($user)->orderByDesc('released_at')->orderByDesc('id')->value('username');

        if ($newest === $username) {
            return;
        }

        // The forward facts come off the state row, because they describe the username this handle
        // WAS, not the one replacing it. A nullable miss is correct for a legacy account.
        $state = $this->state($user);

        $model = new UsernameHistory([
            'user_type'   => $this->morphType($user),
            'user_id'     => $user->getAuthIdentifier(),
            'username'    => $username,
            'set_at'      => $state?->getAttribute('set_at'),
            'origin'      => $state?->getAttribute('origin'),
            'tenant_id'   => $state?->getAttribute('tenant_id') ?? $this->tenants->currentTenantId($user),
            'released_at' => now(),
        ]);
        $model->save();

        $this->prune($user, $this->keep());
    }

    public function prune(Authenticatable $user, int $keep): int
    {
        $keepIds = $this->query($user)
            ->orderByDesc('released_at')
            ->orderByDesc('id')
            ->limit(max(0, $keep))
            ->pluck('id')
            ->all();

        $days = $this->reserveDays();

        $deleted = $this->query($user)
            ->when($keepIds !== [], fn (Builder $query) => $query->whereNotIn('id', $keepIds))
            // A release inside the reserve window is what keeps a handle refused to everyone else,
            // so removing one early would release the handle early. With no window, nothing is held.
            ->when($days > 0, fn (Builder $query) => $query->where('released_at', '<', now()->subDays($days)))
            ->delete();

        return is_numeric($deleted) ? (int) $deleted : 0;
    }

    public function forget(Authenticatable $user): int
    {
        $deleted = $this->query($user)->delete();

        return is_numeric($deleted) ? (int) $deleted : 0;
    }

    public function heldByAnother(string $username, ?Authenticatable $user = null): bool
    {
        $username = Username::normalise($username);
        $days = $this->reserveDays();

        // Zero reserves nothing. It must short-circuit rather than drop the window from the query:
        // a query with no floor would reserve every handle ever released.
        if ($username === '' || $days === 0) {
            return false;
        }

        $tenant = $this->tenants->currentTenantId($user);

        $query = UsernameHistory::query()
            ->where('username', $username)
            ->where('released_at', '>=', now()->subDays($days))
            ->when(
                $tenant === null,
                fn (Builder $query) => $query->whereNull('tenant_id'),
                fn (Builder $query) => $query->where('tenant_id', $tenant),
            );

        // Another account's release only: the asker's own earlier handles never count against them.
        if ($user instanceof Authenticatable) {
            $query->whereNot(
                fn (Builder $own) => $own
                    ->where('user_type', $this->morphType($user))
                    ->where('user_id', $user->getAuthIdentifier()),
            );
        }

        return $query->exists();
    }

    public function snapshot(Authenticatable $user): UsernameSnapshot
    {
        $state = $this->state($user);

        if (! $state instanceof UsernameState) {
            return UsernameSnapshot::empty();
        }

        $setAt = $this->time($state->getAttribute('set_at'));
        $origin = UsernameOrigin::tryParse($state->getAttribute('origin'));
        $reason = $state->getAttribute('change_required_reason');
        $tenant = $state->getAttribute('tenant_id');

        return new UsernameSnapshot(
            setAt: $setAt,
            origin: $origin,
            changeRequiredAt: $this->time($state->getAttribute('change_required_at')),
            changeRequiredReason: is_string($reason) ? $reason : null,
            changeAllowedAt: $this->changeAllowedAt($setAt, $origin),
            tenantId: is_string($tenant) ? $tenant : null,
        );
    }

    public function usernameChanged(
        Authenticatable $user,
        ?string $outgoing,
        UsernameOrigin $origin = UsernameOrigin::Chosen,
        ?CarbonImmutable $at = null,
    ): void {
        $at ??= now()->toImmutable();

        // One transaction, on the one connection both tables share. A crash between the archive
        // write and the state write would otherwise leave a state row describing a username with no
        // release behind it.
        UsernameState::query()->getConnection()->transaction(function () use ($user, $outgoing, $origin, $at): void {
            if (is_string($outgoing) && $outgoing !== '') {
                $this->record($user, $outgoing);
            }

            // upsert against unique(user_type, user_id), never firstOrCreate: the index is the
            // enforcement, not a check a race can slip past.
            UsernameState::query()->upsert(
                [[
                    'user_type' => $this->morphType($user),
                    'user_id'   => $user->getAuthIdentifier(),
                    'tenant_id' => $this->tenants->currentTenantId($user),
                    'set_at'    => $at,
                    'origin'    => $origin->value,
                    // A new username satisfies a forced change, so the flag clears with it.
                    'change_required_at'     => null,
                    'change_required_reason' => null,
                    'created_at'             => $at,
                    'updated_at'             => $at,
                ]],
                ['user_type', 'user_id'],
                ['tenant_id', 'set_at', 'origin', 'change_required_at', 'change_required_reason', 'updated_at'],
            );
        });
    }

    public function requireChange(Authenticatable $user, string $reason): bool
    {
        $state = $this->state($user);

        if ($state instanceof UsernameState && $state->getAttribute('change_required_at') !== null) {
            return false;
        }

        $now = now()->toImmutable();

        UsernameState::query()->upsert(
            [[
                'user_type'              => $this->morphType($user),
                'user_id'                => $user->getAuthIdentifier(),
                'tenant_id'              => $state?->getAttribute('tenant_id') ?? $this->tenants->currentTenantId($user),
                'set_at'                 => $state?->getAttribute('set_at'),
                'origin'                 => $state?->getAttribute('origin'),
                'change_required_at'     => $now,
                'change_required_reason' => $reason,
                'created_at'             => $state?->getAttribute('created_at') ?? $now,
                'updated_at'             => $now,
            ]],
            ['user_type', 'user_id'],
            ['change_required_at', 'change_required_reason', 'updated_at'],
        );

        return true;
    }

    public function clearChangeRequirement(Authenticatable $user): void
    {
        $this->stateQuery($user)->update([
            'change_required_at'     => null,
            'change_required_reason' => null,
            'updated_at'             => now()->toImmutable(),
        ]);
    }

    public function forgetState(Authenticatable $user): int
    {
        $deleted = $this->stateQuery($user)->delete();

        return is_numeric($deleted) ? (int) $deleted : 0;
    }

    public function forgetTenant(string $tenantId): int
    {
        $releases = UsernameHistory::query()->where('tenant_id', $tenantId)->delete();
        $states = UsernameState::query()->where('tenant_id', $tenantId)->delete();

        return (is_numeric($releases) ? (int) $releases : 0) + (is_numeric($states) ? (int) $states : 0);
    }

    /**
     * The cooldown is about how recently the holder CHOSE a username, so it runs only from a
     * chosen one: a handle the system generated at signup, or an administrator set, leaves the
     * holder free to pick their own straight away.
     */
    private function changeAllowedAt(?CarbonImmutable $setAt, ?UsernameOrigin $origin): ?CarbonImmutable
    {
        $days = config('laranail.username-history.change_every_days', 0);

        if (! is_int($days) || $days < 1 || ! $setAt instanceof CarbonImmutable || $origin !== UsernameOrigin::Chosen) {
            return null;
        }

        $allowed = $setAt->addDays($days);

        // Against now() rather than the Carbon instance's own clock, so a test that travels in time and
        // the framework's Date facade see the same present as every other query here.
        return $allowed->greaterThan(now()) ? $allowed : null;
    }

    private function state(Authenticatable $user): ?UsernameState
    {
        return $this->stateQuery($user)->first();
    }

    /** @return Builder<UsernameState> */
    private function stateQuery(Authenticatable $user): Builder
    {
        return UsernameState::query()
            ->where('user_type', $this->morphType($user))
            ->where('user_id', $user->getAuthIdentifier());
    }

    /** @return Builder<UsernameHistory> */
    private function query(Authenticatable $user): Builder
    {
        return UsernameHistory::query()
            ->where('user_type', $this->morphType($user))
            ->where('user_id', $user->getAuthIdentifier());
    }

    private function morphType(Authenticatable $user): string
    {
        return $user instanceof Model ? $user->getMorphClass() : $user::class;
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        return $value instanceof DateTimeInterface ? CarbonImmutable::instance($value) : null;
    }

    private function keep(): int
    {
        $keep = config('laranail.username-history.keep', 10);

        return is_int($keep) ? $keep : 10;
    }

    private function reserveDays(): int
    {
        $days = config('laranail.username-history.reserve_days', 30);

        return is_int($days) ? max(0, $days) : 30;
    }
}
