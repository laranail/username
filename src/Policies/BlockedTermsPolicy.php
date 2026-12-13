<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use Illuminate\Support\Str;
use Simtabi\Laranail\Username\Support\Violation;

/**
 * Refuses a handle that contains a blocked term anywhere. The package ships no word list: what
 * counts as offensive is the application's policy, so the terms come from config or the builder.
 * Separators are ignored, so a term cannot be split with a dot.
 */
final readonly class BlockedTermsPolicy implements UsernamePolicy
{
    /** @var list<string> */
    private array $terms;

    /** @param list<string> $terms */
    public function __construct(array $terms)
    {
        $this->terms = array_values(array_filter(array_map(self::fold(...), $terms), static fn (string $term): bool => $term !== ''));
    }

    public function check(string $username): array
    {
        $folded = self::fold($username);

        foreach ($this->terms as $term) {
            if (str_contains($folded, $term)) {
                return [new Violation('blocked_term')];
            }
        }

        return [];
    }

    private static function fold(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($value)));
    }
}
