<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Exceptions;

use RuntimeException;
use Carbon\CarbonImmutable;
use Simtabi\Laranail\Username\Support\Violation;

/**
 * `changeUsername()` refused the change. Which refusal is told by the named constructor and by the
 * public properties: a cooldown carries `allowedAt`, a reserve-window refusal `reservedUsername`,
 * a policy refusal its `violations`.
 */
final class UsernameChangeRefused extends RuntimeException
{
    /** @param list<Violation> $violations */
    private function __construct(
        string $message,
        public readonly ?CarbonImmutable $allowedAt = null,
        public readonly ?string $reservedUsername = null,
        public readonly array $violations = [],
        public readonly bool $taken = false,
        /** A stable word for the refusal: too_soon, reserved, invalid, taken or vetoed. */
        public readonly string $reason = 'refused',
    ) {
        parent::__construct($message);
    }

    public static function tooSoon(CarbonImmutable $allowedAt): self
    {
        return new self(
            'The username cannot be changed again until ' . $allowedAt->toIso8601String() . '.',
            allowedAt: $allowedAt,
            reason: 'too_soon',
        );
    }

    public static function reserved(string $username): self
    {
        return new self(
            'The username [' . $username . '] was released by another account inside the reserve window.',
            reservedUsername: $username,
            reason: 'reserved',
        );
    }

    /** @param list<Violation> $violations */
    public static function invalid(string $username, array $violations): self
    {
        return new self(
            'The username [' . $username . '] fails the profile: ' . implode(', ', array_map(static fn (Violation $violation): string => $violation->code, $violations)) . '.',
            violations: $violations,
            reason: 'invalid',
        );
    }

    public static function taken(string $username): self
    {
        return new self('The username [' . $username . '] is held by another account.', taken: true, reason: 'taken');
    }

    public static function vetoed(string $username): self
    {
        return new self('A before-change hook refused the username [' . $username . '].', reason: 'vetoed');
    }
}
