<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Styles;

use Generator;
use Random\Randomizer;
use Simtabi\Laranail\Username\Generation\GenerationInput;

/** The local part of the email address, then it with digits. Yields nothing without an email. */
final class EmailStyle implements UsernameStyle
{
    public function candidates(GenerationInput $input, string $separator, Randomizer $random): Generator
    {
        $local = $input->emailLocal();

        if ($local === null) {
            return;
        }

        yield $local;

        while (true) {
            yield $local . $random->getInt(10, 9999);
        }
    }
}
