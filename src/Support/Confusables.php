<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Support;

use Normalizer;

/**
 * What "looks like" means for a handle: the character-level facts the policies and the availability
 * check share, so no two places disagree about it.
 *
 * **The skeleton is a deliberately small subset of UTS #39.** It folds case, compatibility forms
 * (fullwidth, mathematical, circled) through NFKC, and the Cyrillic, Greek and Armenian letters
 * that are indistinguishable from a Latin one in common fonts, then `1` with `l` and `0` with `o`.
 * It is not the full confusables table, which holds thousands of entries and changes with every
 * Unicode release, and it does not fold `rn` to `m`. Two handles with the same skeleton are
 * treated as the same handle for availability; two with different skeletons may still look alike.
 * PHP's `Spoofchecker` has no skeleton method, only a pairwise comparison, which cannot be indexed.
 *
 * Needs `ext-mbstring`. `ext-intl` adds the NFKC step; without it the compatibility forms are left
 * as typed, and the `NormalisationPolicy` that refuses them is skipped too.
 */
final class Confusables
{
    /**
     * Letters that a reader takes for a Latin one, lowercase. Keys are code points so the file
     * holds no lookalike glyph a reviewer cannot tell apart.
     *
     * @var array<int|string, string>
     */
    private const array FOLD = [
        // Cyrillic
        "\u{0430}" => 'a', "\u{0435}" => 'e', "\u{043E}" => 'o', "\u{0440}" => 'p', "\u{0441}" => 'c',
        "\u{0443}" => 'y', "\u{0445}" => 'x', "\u{0456}" => 'i', "\u{0458}" => 'j', "\u{0455}" => 's',
        "\u{04BB}" => 'h', "\u{0501}" => 'd', "\u{051B}" => 'q', "\u{051D}" => 'w', "\u{04CF}" => 'l',
        "\u{0475}" => 'v', "\u{043A}" => 'k', "\u{0442}" => 't', "\u{043D}" => 'h', "\u{043C}" => 'm',
        "\u{0432}" => 'b', "\u{0433}" => 'r',
        // Greek
        "\u{03B1}" => 'a', "\u{03BF}" => 'o', "\u{03C1}" => 'p', "\u{03B9}" => 'i', "\u{03BA}" => 'k',
        "\u{03C4}" => 't', "\u{03C5}" => 'u', "\u{03C7}" => 'x', "\u{03BD}" => 'v', "\u{03C9}" => 'w',
        "\u{03B5}" => 'e', "\u{03B7}" => 'n', "\u{03B2}" => 'b', "\u{03B3}" => 'y',
        // Latin look-alikes outside ASCII
        "\u{0131}" => 'i', "\u{0251}" => 'a', "\u{0261}" => 'g', "\u{01C0}" => 'l', "\u{0269}" => 'i',
        // Armenian
        "\u{0585}" => 'o', "\u{0578}" => 'n', "\u{057D}" => 'u', "\u{0570}" => 'h',
        // The two ASCII pairs nobody can tell apart in a sans-serif face
        '1' => 'l', '0' => 'o',
    ];

    /**
     * Characters a reader cannot see. A handle holding one reads as another handle: control and
     * format characters (zero-width space and joiners, bidirectional marks and overrides, the soft
     * hyphen, the BOM), plus the fillers and selectors that are not format characters.
     */
    private const string INVISIBLE = '/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{E0100}-\x{E01EF}]/u';

    /**
     * Scripts a handle can be made of. Anything else is `Common`, `Inherited` or unassigned.
     *
     * @var list<string>
     */
    private const array SCRIPTS = [
        'Latin', 'Cyrillic', 'Greek', 'Armenian', 'Hebrew', 'Arabic', 'Han', 'Hiragana', 'Katakana',
        'Hangul', 'Bopomofo', 'Devanagari', 'Thai', 'Georgian', 'Bengali', 'Tamil', 'Ethiopic',
    ];

    /** The script mixes UTS #39 calls "highly restrictive": one script, or one of these CJK sets with Latin. */
    private const array ALLOWED_MIXES = [
        ['Latin', 'Han', 'Hiragana', 'Katakana'],
        ['Latin', 'Han', 'Bopomofo'],
        ['Latin', 'Han', 'Hangul'],
    ];

    public static function canNormalise(): bool
    {
        return class_exists(Normalizer::class);
    }

    public static function hasInvisible(string $value): bool
    {
        return preg_match(self::INVISIBLE, $value) === 1;
    }

    public static function isNormalised(string $value): bool
    {
        return ! self::canNormalise() || Normalizer::isNormalized($value, Normalizer::FORM_KC);
    }

    /** The comparison form of a handle for lookalike purposes. Never stored as the handle itself. */
    public static function skeleton(string $value): string
    {
        if (self::canNormalise()) {
            $normalised = Normalizer::normalize($value, Normalizer::FORM_KC);
            $value = is_string($normalised) ? $normalised : $value;
        }

        $value = mb_strtolower($value);
        $value = (string) preg_replace(self::INVISIBLE, '', $value);

        return strtr($value, self::FOLD);
    }

    /**
     * The scripts a handle draws letters from, in a fixed order.
     *
     * @return list<string>
     */
    public static function scripts(string $value): array
    {
        $found = [];

        foreach (self::SCRIPTS as $script) {
            if (preg_match('/\p{' . $script . '}/u', $value) === 1) {
                $found[] = $script;
            }
        }

        return $found;
    }

    /** Whether the scripts a handle uses may sit in one handle. A single script, or a CJK set with Latin. */
    public static function mixesScripts(string $value): bool
    {
        $scripts = self::scripts($value);

        if (count($scripts) < 2) {
            return false;
        }

        foreach (self::ALLOWED_MIXES as $allowed) {
            if (array_diff($scripts, $allowed) === []) {
                return false;
            }
        }

        return true;
    }
}
