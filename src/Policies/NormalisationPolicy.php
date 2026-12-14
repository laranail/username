<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Username\Support\Confusables;

/**
 * Refuses a handle that is not in the one form every comparison assumes: valid UTF-8, free of
 * characters a reader cannot see, and in NFKC. It refuses rather than rewrites, because the value
 * the application stores is the value the user typed, and a check that approved a rewritten copy
 * would approve something other than what gets stored.
 *
 * Added by the builder whenever a profile allows non-ASCII letters; an ASCII profile already refuses
 * every one of these through the characters policy.
 */
final readonly class NormalisationPolicy implements UsernamePolicy
{
    public function check(string $username): array
    {
        if (! mb_check_encoding($username, 'UTF-8')) {
            return [new Violation('invalid_encoding')];
        }

        $violations = [];

        if (Confusables::hasInvisible($username)) {
            $violations[] = new Violation('invisible_characters');
        }

        if (! Confusables::isNormalised($username)) {
            $violations[] = new Violation('not_normalised');
        }

        return $violations;
    }
}
