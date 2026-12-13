<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Availability;

/** Whether a normalised handle can be given to an account right now. */
enum Availability: string
{
    case Available = 'available';

    /** Another account holds it today. */
    case Taken = 'taken';

    /** Another account released it inside the reserve window. */
    case Reserved = 'reserved';

    public function isAvailable(): bool
    {
        return $this === self::Available;
    }
}
