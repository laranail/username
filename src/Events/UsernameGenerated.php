<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Events;

/** A username was generated for someone. Carries the profile and style, never the handle. */
final readonly class UsernameGenerated
{
    public function __construct(
        public string $profile,
        public string $style,
    ) {}
}
