<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Tests\Fixtures;

/** A user whose route binding also resolves handles it has released. */
class FollowingUser extends User
{
    public function usernameFollowsRenames(): bool
    {
        return true;
    }

    public function usernameRedirectDays(): ?int
    {
        return 30;
    }
}
