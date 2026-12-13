<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Exceptions;

use RuntimeException;
use Carbon\CarbonImmutable;

/**
 * `changeUsername()` refused a change. Two reasons, told apart by what the exception carries:
 * `allowedAt` is set when the cooldown stops the holder, `reservedUsername` when another account
 * released the handle inside the reserve window.
 *
 * Carries no account and no earlier handle, so reporting it in a log discloses nothing the caller
 * did not already hold.
 */
final class UsernameChangeRefused extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly ?CarbonImmutable $allowedAt = null,
        public readonly ?string $reservedUsername = null,
    ) {
        parent::__construct($message);
    }

    public static function tooSoon(CarbonImmutable $allowedAt): self
    {
        return new self(
            'The username cannot be changed again until ' . $allowedAt->toIso8601String() . '.',
            allowedAt: $allowedAt,
        );
    }

    public static function reserved(string $username): self
    {
        return new self(
            'The username [' . $username . '] was released by another account inside the reserve window.',
            reservedUsername: $username,
        );
    }
}
