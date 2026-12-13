<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Tests\Fixtures;

use RuntimeException;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;

/** A store whose every call fails, to prove what the rules and the atomic path do when it does. */
final class ThrowingStore implements UsernameHistoryStore
{
    public function releases(Authenticatable $user, int $limit): array
    {
        throw new RuntimeException('store down');
    }

    public function record(Authenticatable $user, string $username): void
    {
        throw new RuntimeException('store down');
    }

    public function prune(Authenticatable $user, int $keep): int
    {
        throw new RuntimeException('store down');
    }

    public function forget(Authenticatable $user): int
    {
        throw new RuntimeException('store down');
    }

    public function heldByAnother(string $username, ?Authenticatable $user = null): bool
    {
        throw new RuntimeException('store down');
    }
}
