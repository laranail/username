<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Support;

use Simtabi\Laranail\Username\Availability\Availability;

/** The answer to "may this be a username": the stored form, every policy violation, and availability. */
final readonly class UsernameCheck
{
    /**
     * @param list<Violation> $violations
     * @param list<string> $suggestions free alternatives, when the caller asked for them
     */
    public function __construct(
        public string $normalised,
        public array $violations,
        public Availability $availability,
        public array $suggestions = [],
    ) {}

    public function passes(): bool
    {
        return $this->violations === [] && $this->availability->isAvailable();
    }
}
