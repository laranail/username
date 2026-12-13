<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use Illuminate\Support\Str;
use Simtabi\Laranail\Username\Support\Violation;

/**
 * Refuses the names a platform keeps for itself (`admin`, `support`, route words). Separators and
 * case are ignored on both sides, so `Ad.min` is `admin`. Matching is whole-name: a reserved word
 * inside a longer handle is the blocked-terms policy's job.
 */
final readonly class ReservedWordsPolicy implements UsernamePolicy
{
    /** @var array<string, true> */
    private array $reserved;

    /** @param list<string> $names */
    public function __construct(array $names)
    {
        $this->reserved = array_fill_keys(array_filter(array_map(self::fold(...), $names), static fn (string $name): bool => $name !== ''), true);
    }

    public function check(string $username): array
    {
        return isset($this->reserved[self::fold($username)]) ? [new Violation('reserved_word')] : [];
    }

    private static function fold(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($value)));
    }
}
