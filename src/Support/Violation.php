<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Support;

/**
 * One reason a candidate username failed a policy. It carries a code and the numbers a message
 * needs, never the candidate itself and never a configured term, so a rendered violation cannot
 * leak which blocked word or reserved name was matched.
 */
final readonly class Violation
{
    /** @param array<string, int|string> $replace */
    public function __construct(
        public string $code,
        public array $replace = [],
    ) {}

    /** The translation key under the package's namespace. */
    public function key(): string
    {
        return 'laranail/username::policy.' . $this->code;
    }
}
