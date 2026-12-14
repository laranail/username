<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Claims;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Models\UsernameClaim;
use Simtabi\Laranail\Username\Contracts\TenantResolver;
use Simtabi\Laranail\Username\Contracts\UsernameClaims;

final readonly class EloquentUsernameClaims implements UsernameClaims
{
    public function __construct(private TenantResolver $tenants) {}

    public function grant(Authenticatable $user, string $username, ?string $reason = null): void
    {
        $username = Username::normalise($username);

        if ($username === '') {
            return;
        }

        // Against the unique index rather than a read first, so two administrators approving the
        // same claim cannot race into a duplicate.
        UsernameClaim::query()->upsert(
            [[
                'user_type'  => $this->morphType($user),
                'user_id'    => $user->getAuthIdentifier(),
                'username'   => $username,
                'reason'     => $reason,
                'tenant_id'  => $this->tenants->currentTenantId($user),
                'granted_at' => now(),
            ]],
            ['user_type', 'user_id', 'username'],
            ['reason', 'granted_at'],
        );
    }

    public function revoke(Authenticatable $user, string $username): int
    {
        $deleted = $this->query($user)->where('username', Username::normalise($username))->delete();

        return is_numeric($deleted) ? (int) $deleted : 0;
    }

    public function holds(Authenticatable $user, string $username): bool
    {
        return $this->query($user)->where('username', Username::normalise($username))->exists();
    }

    /** @return \Illuminate\Database\Eloquent\Builder<UsernameClaim> */
    private function query(Authenticatable $user): \Illuminate\Database\Eloquent\Builder
    {
        return UsernameClaim::query()
            ->where('user_type', $this->morphType($user))
            ->where('user_id', $user->getAuthIdentifier());
    }

    private function morphType(Authenticatable $user): string
    {
        return $user instanceof Model ? $user->getMorphClass() : $user::class;
    }
}
