<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Which tenant a row being written belongs to.
 *
 * Resolved at WRITE time only, and the answer is stamped on the row. Nothing reads a tenant to
 * find rows: a purge six months later must find them whatever tenancy context it runs in.
 */
interface TenantResolver
{
    /** Null in a non-tenant application, which is the shipped default. */
    public function currentTenantId(?Authenticatable $user = null): ?string;
}
