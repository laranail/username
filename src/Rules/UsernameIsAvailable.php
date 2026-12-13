<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Rules;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Simtabi\Laranail\Username\Availability\UsernameAvailability;

/**
 * Fails a handle another account holds or released inside the reserve window. Taken and reserved
 * read the same, so the message never says which, and never which account.
 */
final readonly class UsernameIsAvailable implements ValidationRule
{
    public function __construct(
        private UsernameAvailability $availability,
        private ?Authenticatable $user = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ! $this->availability->check($value, $this->user)->isAvailable()) {
            $fail('laranail/username::messages.reserved')->translate();
        }
    }
}
