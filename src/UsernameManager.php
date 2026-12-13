<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Hooks\UsernameHooks;
use Simtabi\Laranail\Username\Support\UsernameCheck;
use Simtabi\Laranail\Username\Builder\ProfileRegistry;
use Simtabi\Laranail\Username\Builder\UsernameProfile;
use Simtabi\Laranail\Username\Generation\GenerationInput;
use Simtabi\Laranail\Username\Generation\UsernameGenerator;
use Simtabi\Laranail\Username\Availability\UsernameAvailability;

/**
 * The one object an application, a controller or the model trait talks to: profiles, checking,
 * generation and hooks behind one door. Everything in it is a thin delegate, so it can be replaced
 * piece by piece through the container.
 */
final readonly class UsernameManager
{
    public function __construct(
        private ProfileRegistry $profiles,
        private UsernameAvailability $availability,
        private UsernameGenerator $generator,
        private UsernameHooks $hooks,
    ) {}

    public function profile(?string $name = null): UsernameProfile
    {
        return $this->profiles->get($name);
    }

    public function profiles(): ProfileRegistry
    {
        return $this->profiles;
    }

    public function hooks(): UsernameHooks
    {
        return $this->hooks;
    }

    /** Policies and availability for a candidate, as the account `$for` would see them. */
    public function check(string $candidate, ?Authenticatable $for = null, ?string $profile = null): UsernameCheck
    {
        $profile = $this->profiles->get($profile);
        $normalised = $profile->normalise($candidate);

        return new UsernameCheck(
            $normalised,
            $profile->violations($normalised),
            $this->availability->check($normalised, $for),
        );
    }

    public function generate(GenerationInput $input, ?string $profile = null, ?string $style = null, ?Authenticatable $for = null): string
    {
        return $this->generator->generate($input, $profile, $style, $for);
    }

    /** @return list<string> */
    public function suggest(GenerationInput $input, int $count = 5, ?string $profile = null, ?string $style = null, ?Authenticatable $for = null): array
    {
        return $this->generator->suggest($input, $count, $profile, $style, $for);
    }
}
