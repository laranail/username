<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Builder;

use InvalidArgumentException;
use Simtabi\Laranail\Username\Policies\LengthPolicy;
use Simtabi\Laranail\Username\Policies\PatternPolicy;
use Simtabi\Laranail\Username\Policies\ScriptsPolicy;
use Simtabi\Laranail\Username\Policies\UsernamePolicy;
use Simtabi\Laranail\Username\Policies\CharactersPolicy;
use Simtabi\Laranail\Username\Policies\BlockedTermsPolicy;
use Simtabi\Laranail\Username\Policies\NormalisationPolicy;
use Simtabi\Laranail\Username\Policies\ReservedWordsPolicy;

/**
 * The fluent way to define a username standard, and the one path every profile takes: config
 * arrays, `define()` closures and tests all end in `build()`.
 *
 *     UsernameBuilder::make('social')->length(3, 20)->separators('_')->reserve(['admin'])->build();
 *
 * A builder is a query-style surface, so it is mutable and chained; the profile it builds is
 * immutable.
 */
final class UsernameBuilder
{
    private int $min = 3;

    private int $max = 30;

    private string $separators = '._-';

    private bool $lowercase = true;

    private bool $startWithLetter = true;

    private bool $numericOnly = false;

    private bool $unicode = false;

    private string $style = 'name';

    private ?string $generationSeparator = null;

    /** @var list<string> */
    private array $reserved = [];

    /** @var list<string> */
    private array $blocked = [];

    /** @var list<string> */
    private array $patterns = [];

    /** @var list<UsernamePolicy> */
    private array $custom = [];

    private function __construct(private readonly string $name) {}

    public static function make(string $name = 'default'): self
    {
        return new self($name);
    }

    /**
     * @param array<mixed> $config one entry of `laranail.username.profiles`
     * @param list<string> $reserved names added to the entry's own `reserved` list
     */
    public static function fromArray(string $name, array $config, array $reserved = []): self
    {
        $builder = new self($name);

        $length = $config['length'] ?? [3, 30];

        if (is_array($length) && count($length) === 2 && is_int($length[0] ?? null) && is_int($length[1] ?? null)) {
            $builder->length($length[0], $length[1]);
        }

        if (is_string($config['separators'] ?? null)) {
            $builder->separators($config['separators']);
        }

        $builder->lowercase = ($config['lowercase'] ?? true) !== false;
        $builder->startWithLetter = ($config['start_with_letter'] ?? true) !== false;
        $builder->numericOnly = ($config['allow_numeric_only'] ?? false) === true;
        $builder->unicode = ($config['unicode'] ?? false) === true;

        if (is_string($config['style'] ?? null)) {
            $builder->style($config['style']);
        }

        if (is_string($config['separator'] ?? null)) {
            $builder->generationSeparator = $config['separator'];
        }

        $builder->reserve([...$reserved, ...self::strings($config['reserved'] ?? [])]);
        $builder->block(self::strings($config['blocked_terms'] ?? []));
        $builder->deny(self::strings($config['forbidden_patterns'] ?? []));

        return $builder;
    }

    public function length(int $min, int $max): self
    {
        // Validated here as well as in the policy, so the error names the builder call.
        if ($min < 1 || $max < $min) {
            throw new InvalidArgumentException("A username length of [{$min}, {$max}] is not a usable range.");
        }

        $this->min = $min;
        $this->max = $max;

        return $this;
    }

    /** The separator characters a username may contain, such as `._-`. An empty string allows none. */
    public function separators(string $characters): self
    {
        $this->separators = $characters;

        return $this;
    }

    public function lowercase(bool $lowercase = true): self
    {
        $this->lowercase = $lowercase;

        return $this;
    }

    public function startWithLetter(bool $required = true): self
    {
        $this->startWithLetter = $required;

        return $this;
    }

    public function allowNumericOnly(bool $allowed = true): self
    {
        $this->numericOnly = $allowed;

        return $this;
    }

    public function unicode(bool $allowed = true): self
    {
        $this->unicode = $allowed;

        return $this;
    }

    /** @param list<string> $names */
    public function reserve(array $names): self
    {
        $this->reserved = array_values(array_unique([...$this->reserved, ...$names]));

        return $this;
    }

    /** @param list<string> $terms */
    public function block(array $terms): self
    {
        $this->blocked = array_values(array_unique([...$this->blocked, ...$terms]));

        return $this;
    }

    /** @param list<string> $patterns */
    public function deny(array $patterns): self
    {
        $this->patterns = array_values(array_unique([...$this->patterns, ...$patterns]));

        return $this;
    }

    public function policy(UsernamePolicy $policy): self
    {
        $this->custom[] = $policy;

        return $this;
    }

    /** The generation style (`name`, `email`, `words`, `random`, or a registered one). */
    public function style(string $style): self
    {
        $this->style = $style;

        return $this;
    }

    /** The separator generated handles join words with. Defaults to the first allowed separator. */
    public function generatedSeparator(string $separator): self
    {
        $this->generationSeparator = $separator;

        return $this;
    }

    public function build(): UsernameProfile
    {
        $policies = [
            new LengthPolicy($this->min, $this->max),
            new CharactersPolicy($this->separators, $this->startWithLetter, $this->numericOnly, $this->unicode),
        ];

        // Lookalike and invisible-character protection, for the profiles that let non-ASCII letters
        // in. An ASCII profile refuses all of it through CharactersPolicy.
        if ($this->unicode) {
            $policies[] = new NormalisationPolicy;
            $policies[] = new ScriptsPolicy;
        }

        if ($this->reserved !== []) {
            $policies[] = new ReservedWordsPolicy($this->reserved);
        }

        if ($this->blocked !== []) {
            $policies[] = new BlockedTermsPolicy($this->blocked);
        }

        if ($this->patterns !== []) {
            $policies[] = new PatternPolicy($this->patterns);
        }

        $separator = $this->generationSeparator ?? mb_substr($this->separators, 0, 1);

        if ($separator !== '' && ! str_contains($this->separators, $separator)) {
            throw new InvalidArgumentException("The generated separator [{$separator}] is not among the allowed separators [{$this->separators}].");
        }

        return new UsernameProfile(
            name: $this->name,
            lowercase: $this->lowercase,
            max: $this->max,
            style: $this->style,
            separator: $separator,
            policies: [...$policies, ...$this->custom],
        );
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
