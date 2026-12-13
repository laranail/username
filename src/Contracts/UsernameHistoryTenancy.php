<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Contracts;

/**
 * Per-tenant deletion. A capability, discovered with `instanceof`, so a store written without
 * tenancy keeps working. A tenant's deletion should take its username history with it.
 */
interface UsernameHistoryTenancy
{
    /** Remove every archived username and state row stamped with this tenant. Returns rows removed. */
    public function forgetTenant(string $tenantId): int;
}
