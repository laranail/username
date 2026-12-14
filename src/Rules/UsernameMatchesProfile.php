<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Rules;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\UsernameManager;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Fails a candidate against the profile's policies (length, characters, reserved words, blocked
 * terms, forbidden patterns), one message per violation. Availability is a separate rule, so a form
 * can show a policy error without spending a database query.
 */
final readonly class UsernameMatchesProfile implements ValidationRule
{
    public function __construct(
        private UsernameManager $manager,
        private ?string $profile = null,
        private ?Authenticatable $for = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('laranail/username::policy.invalid_characters')->translate();

            return;
        }

        foreach ($this->manager->violations($value, $this->for, $this->profile) as $violation) {
            $fail($violation->key())->translate($violation->replace);
        }
    }
}
