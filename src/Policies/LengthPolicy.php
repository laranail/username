<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Policies;

use InvalidArgumentException;
use Simtabi\Laranail\Username\Support\Violation;

final readonly class LengthPolicy implements UsernamePolicy
{
    public function __construct(
        public int $min,
        public int $max,
    ) {
        if ($min < 1 || $max < $min) {
            throw new InvalidArgumentException("A username length of [{$min}, {$max}] is not a usable range.");
        }
    }

    public function check(string $username): array
    {
        $length = mb_strlen($username);

        return match (true) {
            $length < $this->min => [new Violation('length_min', ['min' => $this->min])],
            $length > $this->max => [new Violation('length_max', ['max' => $this->max])],
            default              => [],
        };
    }
}
