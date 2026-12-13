<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Contracts;

use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Support\UsernameRelease;
use Simtabi\Laranail\Username\Support\UsernameSnapshot;

/**
 * The surface of an account that uses `HasUsername`, as the REST API and anything else that cannot
 * name a trait needs it. Adding `implements UsernameHolder` to the model is what opts it into the
 * API; the trait supplies every method.
 */
interface UsernameHolder
{
    public function usernameColumn(): string;

    public function usernameProfile(): ?string;

    public function changeUsername(string $username, UsernameOrigin $origin = UsernameOrigin::Chosen): void;

    public function usernameSnapshot(): UsernameSnapshot;

    /** @return list<UsernameRelease> */
    public function previousUsernames(int $limit = 5): array;
}
