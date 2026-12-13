<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Generation;

use Illuminate\Support\Str;

/** What a style may build a handle from. Every field is optional; a style uses what it can. */
final readonly class GenerationInput
{
    public function __construct(
        public ?string $name = null,
        public ?string $email = null,
        public ?string $seed = null,
    ) {}

    /**
     * Lowercase ASCII words from the name, else the seed, else the email's local part (a plus tag
     * dropped), so a name-based style still has something to build from for an account with no name.
     *
     * @return list<string>
     */
    public function nameWords(): array
    {
        $source = $this->name ?? $this->seed;

        if ($source === null || self::words($source) === []) {
            $source = $this->email !== null && str_contains($this->email, '@')
                ? explode('+', explode('@', $this->email, 2)[0], 2)[0]
                : '';
        }

        return self::words($source);
    }

    /** The local part of the email, as one cleaned word (dots and plus tags dropped). */
    public function emailLocal(): ?string
    {
        if ($this->email === null || ! str_contains($this->email, '@')) {
            return null;
        }

        $local = explode('@', $this->email, 2)[0];
        $local = explode('+', $local, 2)[0];
        $local = (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($local)));

        return $local === '' ? null : $local;
    }

    /** @return list<string> */
    private static function words(string $value): array
    {
        preg_match_all('/[a-z0-9]+/', Str::lower(Str::ascii($value)), $matches);

        return $matches[0];
    }
}
