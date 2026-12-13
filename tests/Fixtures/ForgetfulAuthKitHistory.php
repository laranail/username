<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests\Fixtures;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\AuthKit\Contracts\UsernameHistoryInterface;

/**
 * The negative control: an implementation of authkit's contract with one deliberate defect. It
 * asks the store about the handle without naming the account, so an account's own earlier handle
 * reads as held by another. The shared assertions must fail on it, or they prove nothing.
 */
final readonly class ForgetfulAuthKitHistory implements UsernameHistoryInterface
{
    public function __construct(private UsernameHistoryStore $releases) {}

    public function rule(Authenticatable $user): ?ValidationRule
    {
        return null;
    }

    public function heldByAnother(string $username, Authenticatable $user): bool
    {
        return $this->releases->heldByAnother($username, null);
    }

    public function remember(Authenticatable $user, string $username): void
    {
        $this->releases->record($user, $username);
    }

    /** @return list<CarbonImmutable> */
    public function changedAt(Authenticatable $user): array
    {
        return [];
    }

    public function changeAllowedAt(Authenticatable $user): ?CarbonImmutable
    {
        return null;
    }

    public function forget(Authenticatable $user): void
    {
        $this->releases->forget($user);
    }
}
