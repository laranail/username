<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Styles;

use Generator;
use Random\Randomizer;
use Simtabi\Laranail\Username\Generation\GenerationInput;

/** An opaque handle with no personal content: `user` plus lowercase letters and digits. */
final class RandomStyle implements UsernameStyle
{
    // No 0/1/l/o/i: a handle read aloud or typed from print should not hide a lookalike.
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function candidates(GenerationInput $input, string $separator, Randomizer $random): Generator
    {
        while (true) {
            yield 'user' . $random->getBytesFromString(self::ALPHABET, 8);
        }
    }
}
