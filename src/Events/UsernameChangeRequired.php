<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A change was forced on an account (`requireUsernameChange()`). Ids only; the reason stays in the state row. */
final readonly class UsernameChangeRequired implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $userType,
        public string $userId,
    ) {}
}
