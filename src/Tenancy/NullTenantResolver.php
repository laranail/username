<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Tenancy;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\UsernameHistory\Contracts\TenantResolver;

/**
 * The default. Stores NULL, so a non-tenant application behaves exactly as it did before
 * `tenant_id` existed.
 */
final class NullTenantResolver implements TenantResolver
{
    public function currentTenantId(?Authenticatable $user = null): ?string
    {
        return null;
    }
}
