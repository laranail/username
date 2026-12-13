<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Styles;

use Generator;
use Random\Randomizer;
use Simtabi\Laranail\Username\Generation\GenerationInput;

/** `quiet.otter`, `brave.falcon42`: two words from {@see WordLists}, for accounts with no name. */
final class WordsStyle implements UsernameStyle
{
    public function candidates(GenerationInput $input, string $separator, Randomizer $random): Generator
    {
        $adjectives = WordLists::ADJECTIVES;
        $nouns = WordLists::NOUNS;
        $round = 0;

        while (true) {
            $adjective = $adjectives[$random->getInt(0, count($adjectives) - 1)];
            $noun = $nouns[$random->getInt(0, count($nouns) - 1)];

            // Plain pairs first; digits once the pairs start colliding.
            yield $adjective . $separator . $noun . ($round++ < 6 ? '' : $random->getInt(10, 999));
        }
    }
}
