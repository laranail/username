<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Support;

use Illuminate\Support\Str;

/**
 * The one definition of "the same handle".
 *
 * `@Ama` and `@ama ` are one handle, so every comparison this package makes (the reserve window,
 * the case-only-change check, the own-history lookup) and every value it stores goes through here.
 * It does not touch what the application keeps in its own users table.
 */
final class Username
{
    public static function normalise(string $username): string
    {
        return Str::lower(trim($username));
    }
}
