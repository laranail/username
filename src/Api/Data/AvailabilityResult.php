<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Api\Data;

/** The answer the availability endpoint serialises. Taken and reserved are one `available: false`. */
final readonly class AvailabilityResult
{
    /**
     * @param list<array{code: string, message: string}> $violations
     * @param list<string>|null $suggestions null when none were asked for
     */
    public function __construct(
        public string $username,
        public bool $available,
        public array $violations,
        public ?array $suggestions = null,
    ) {}
}
