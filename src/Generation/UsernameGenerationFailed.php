<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Generation;

use RuntimeException;

/** Every candidate inside the attempt budget failed a policy or was unavailable. */
final class UsernameGenerationFailed extends RuntimeException
{
    public static function afterAttempts(int $attempts, string $profile, string $style): self
    {
        return new self("No available username within {$attempts} attempts (profile [{$profile}], style [{$style}]).");
    }
}
