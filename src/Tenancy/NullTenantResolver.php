<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tenancy;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Contracts\TenantResolver;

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
