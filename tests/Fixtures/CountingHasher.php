<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests\Fixtures;

use Illuminate\Contracts\Hashing\Hasher;

/** Counts how many times the hasher is asked to compare, to prove a missing account still costs one. */
final class CountingHasher implements Hasher
{
    public int $checks = 0;

    public function __construct(private readonly Hasher $inner) {}

    /** @return array<array-key, mixed> */
    public function info($hashedValue): array
    {
        return $this->inner->info($hashedValue);
    }

    /** @param array<string, mixed> $options */
    public function make($value, array $options = []): string
    {
        return $this->inner->make($value, $options);
    }

    /** @param array<string, mixed> $options */
    public function check($value, $hashedValue, array $options = []): bool
    {
        $this->checks++;

        return $this->inner->check($value, $hashedValue, $options);
    }

    /** @param array<string, mixed> $options */
    public function needsRehash($hashedValue, array $options = []): bool
    {
        return $this->inner->needsRehash($hashedValue, $options);
    }
}
