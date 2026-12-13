<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver;

/**
 * Single-database tenancy: read the tenant off the user model's own column, `tenant_id` by default.
 *
 * No dependency on any tenancy package. Tenant-per-database and ambient-context tenancy get a
 * one-class recipe in `docs/recipes/tenancy.md` instead of a shipped adapter, because shipping one
 * means depending on that package's API and tracking it.
 */
final class UserColumnTenantResolver implements TenantResolver
{
    public function currentTenantId(?Authenticatable $user = null): ?string
    {
        if (! $user instanceof Model) {
            return null;
        }

        $column = config('laranail.username-history.tenancy.user_column', 'tenant_id');
        $column = is_string($column) && $column !== '' ? $column : 'tenant_id';

        $value = $user->getAttribute($column);

        // Cast rather than reject: a tenant key is as often an int as a uuid, and the column is a
        // string. An empty string is not a tenant.
        if (is_int($value) || (is_string($value) && $value !== '')) {
            return (string) $value;
        }

        return null;
    }
}
