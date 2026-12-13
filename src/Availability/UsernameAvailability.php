<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Availability;

use Illuminate\Contracts\Auth\Authenticatable;

/** The seam for "is this handle free". The shipped implementation reads the configured models. */
interface UsernameAvailability
{
    /** @param Authenticatable|null $for the account asking; its own current and released handles never count against it */
    public function check(string $username, ?Authenticatable $for = null): Availability;
}
