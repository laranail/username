<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Support;

/**
 * How the current username came to be.
 *
 * Null in storage means "nobody recorded it", which is what a legacy account is, so there is no
 * `Unknown` case: a case with no writer would be an unused extension point.
 */
enum UsernameOrigin: string
{
    /** The account holder chose it. */
    case Chosen = 'chosen';

    /** The system generated it: derived from an email address, a provider profile or a sequence. */
    case Generated = 'generated';

    /** Someone with authority over the account set it, as a moderation rename does. */
    case Admin = 'admin';

    /** Null-tolerant parse, for a column that may hold anything an earlier version wrote. */
    public static function tryParse(mixed $value): ?self
    {
        return is_string($value) ? self::tryFrom($value) : null;
    }
}
