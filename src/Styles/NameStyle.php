<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Styles;

use Generator;
use Random\Randomizer;
use Simtabi\Laranail\Username\Generation\GenerationInput;

/** `ada.lovelace`, `adalovelace`, `a.lovelace`, then the best of them with digits. */
final class NameStyle implements UsernameStyle
{
    public function candidates(GenerationInput $input, string $separator, Randomizer $random): Generator
    {
        $words = $input->nameWords();

        if ($words === []) {
            return;
        }

        $first = $words[0];
        $last = $words[count($words) - 1];

        $bases = count($words) > 1
            ? [$first . $separator . $last, $first . $last, $first[0] . $separator . $last, $first . $separator . $last[0], $last . $separator . $first]
            : [$first];

        foreach (array_unique($bases) as $base) {
            yield $base;
        }

        // Endless tail: the best base with two to four digits. The generator's attempt budget ends it.
        while (true) {
            yield $bases[0] . self::digits($random);
        }
    }

    private static function digits(Randomizer $random): string
    {
        return (string) $random->getInt(10 ** ($random->getInt(1, 3)), 10 ** 4 - 1);
    }
}
