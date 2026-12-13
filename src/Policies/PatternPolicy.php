<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use InvalidArgumentException;
use Simtabi\Laranail\Username\Support\Violation;

/** Refuses a handle matching any forbidden regular expression, such as `/^user\d+$/`. */
final readonly class PatternPolicy implements UsernamePolicy
{
    /** @param list<string> $patterns full patterns with delimiters */
    public function __construct(public array $patterns)
    {
        foreach ($patterns as $pattern) {
            // A pattern that does not compile would otherwise fail open on every candidate.
            if (@preg_match($pattern, '') === false) {
                throw new InvalidArgumentException("The forbidden username pattern [{$pattern}] is not a valid regular expression.");
            }
        }
    }

    public function check(string $username): array
    {
        foreach ($this->patterns as $pattern) {
            if (preg_match($pattern, $username) === 1) {
                return [new Violation('forbidden_pattern')];
            }
        }

        return [];
    }
}
