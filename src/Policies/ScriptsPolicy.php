<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Username\Support\Confusables;

/**
 * One script per handle: `pаypal` with a Cyrillic `а` is the textbook impersonation, and it passes a
 * letters-only check. The CJK mixes that are ordinary in Japanese, Chinese and Korean text are
 * allowed (see {@see Confusables::mixesScripts()}). Added whenever a profile allows non-ASCII letters.
 */
final readonly class ScriptsPolicy implements UsernamePolicy
{
    public function check(string $username): array
    {
        return Confusables::mixesScripts($username) ? [new Violation('mixed_scripts')] : [];
    }
}
