<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Builder;

use Illuminate\Support\Str;
use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Username\Policies\UsernamePolicy;

/**
 * A built, immutable username standard: how a candidate is normalised, the policies it must pass,
 * and the style and separator used when one is generated. Built by {@see UsernameBuilder}, looked up
 * by name through {@see ProfileRegistry}.
 */
final readonly class UsernameProfile
{
    /** @param list<UsernamePolicy> $policies */
    public function __construct(
        public string $name,
        public bool $lowercase,
        public int $max,
        public string $style,
        public string $separator,
        public array $policies,
    ) {}

    /** The stored form: trimmed, and lowercased when the profile says so. */
    public function normalise(string $username): string
    {
        $username = trim($username);

        return $this->lowercase ? Str::lower($username) : $username;
    }

    /** Cut a generated candidate to the length limit without leaving a trailing separator. */
    public function fit(string $username): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+$/u', '', mb_substr($username, 0, $this->max));
    }

    /** @return list<Violation> */
    public function violations(string $username): array
    {
        $username = $this->normalise($username);
        $violations = [];

        foreach ($this->policies as $policy) {
            array_push($violations, ...$policy->check($username));
        }

        return $violations;
    }
}
