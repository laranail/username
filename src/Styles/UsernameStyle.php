<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Styles;

use Generator;
use Random\Randomizer;
use Simtabi\Laranail\Username\Generation\GenerationInput;

/**
 * A strategy that proposes candidate handles, best first. It knows nothing of policies or
 * availability: the generator filters what it yields, and a style that runs dry or never ends is
 * both fine, because the generator caps the attempts.
 */
interface UsernameStyle
{
    /** @return Generator<int, string> */
    public function candidates(GenerationInput $input, string $separator, Randomizer $random): Generator;
}
