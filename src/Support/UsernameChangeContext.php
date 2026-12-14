<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Support;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * What a store is told about a change besides the outgoing handle: the incoming one (so its
 * lookalike skeleton can be kept), who made the change, and why. Every field is optional, because
 * the callers that know none of it, such as an import, are legitimate.
 */
final readonly class UsernameChangeContext
{
    public function __construct(
        public ?string $incoming = null,
        public ?Authenticatable $changedBy = null,
        public ?string $reason = null,
        /** Keep the outgoing handle reserved until this moment, overriding the ordinary window. */
        public ?DateTimeInterface $reservedUntil = null,
    ) {}
}
