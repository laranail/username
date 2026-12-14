<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Support;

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
    /** An account key or database value as the string this package stores; anything else is empty. */
    public static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    public static function normalise(string $username): string
    {
        return Str::lower(trim($username));
    }
}
