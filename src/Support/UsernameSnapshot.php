<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Support;

use Carbon\CarbonImmutable;

/**
 * Every per-account username fact, in one value. Never null: an account with no state row gets
 * `empty()`, so no caller writes `?->` and no accessor answers "I do not know whether this is
 * installed".
 *
 * `setAt` describes the username that is current **now**. An archived release carries its own
 * `setAt` for the handle it holds, which is a different username; neither is a copy of the other.
 *
 * `changeAllowedAt` is the earliest moment the account may choose another username, or null when it
 * may now. The store computes it from `setAt` and `change_every_days`, so a snapshot read after the
 * cooldown has passed answers null.
 */
final readonly class UsernameSnapshot
{
    public function __construct(
        public ?CarbonImmutable $setAt = null,
        public ?UsernameOrigin $origin = null,
        public ?CarbonImmutable $changeRequiredAt = null,
        public ?string $changeRequiredReason = null,
        public ?CarbonImmutable $changeAllowedAt = null,
        public ?string $tenantId = null,
    ) {}

    /** The snapshot of an account with no state row: everything unknown, nothing required. */
    public static function empty(): self
    {
        return new self;
    }

    /** Whether the account holder chose the current username, as opposed to it being assigned. */
    public function chosen(): bool
    {
        return $this->origin === UsernameOrigin::Chosen;
    }

    /** Whether a username change has been forced and not yet satisfied. */
    public function changeRequired(): bool
    {
        return $this->changeRequiredAt instanceof CarbonImmutable;
    }

    /** Whether the cooldown currently stops the holder from choosing another username. */
    public function coolingDown(): bool
    {
        return $this->changeAllowedAt instanceof CarbonImmutable;
    }

    /** Whether anything is known about the current username at all. */
    public function known(): bool
    {
        return $this->setAt instanceof CarbonImmutable || $this->origin instanceof UsernameOrigin;
    }
}
