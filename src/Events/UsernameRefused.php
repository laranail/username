<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Events;

/**
 * `changeUsername()` refused a change. For metrics and abuse signals: how often handles are refused,
 * and for which reason, without storing what was asked for. Like {@see UsernameChanged} it carries
 * no handle; `codes` are the policy violation codes (`reserved_word`, `mixed_scripts`, ...) and are
 * empty unless the refusal was `invalid`.
 */
final readonly class UsernameRefused
{
    /** @param list<string> $codes */
    public function __construct(
        public string $userType,
        public string $userId,
        public string $reason,
        public array $codes = [],
    ) {}
}
