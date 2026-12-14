<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Username\Hooks\UsernameHooks;
use Simtabi\Laranail\Username\Support\UsernameCheck;
use Simtabi\Laranail\Username\Builder\ProfileRegistry;
use Simtabi\Laranail\Username\Builder\UsernameProfile;
use Simtabi\Laranail\Username\Contracts\UsernameClaims;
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
        private UsernameClaims $claims,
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

    public function claims(): UsernameClaims
    {
        return $this->claims;
    }

    /**
     * The profile's violations for a candidate, as the account `$for` would see them: an account
     * with an approved claim on a reserved name is not refused for reserving it.
     *
     * @return list<Violation>
     */
    public function violations(string $candidate, ?Authenticatable $for = null, ?string $profile = null): array
    {
        $profile = $this->profiles->get($profile);
        $normalised = $profile->normalise($candidate);
        $violations = $profile->violations($normalised);

        $reserved = array_filter($violations, static fn (Violation $violation): bool => $violation->code === 'reserved_word');

        if ($reserved !== [] && $for instanceof Authenticatable && $this->claims->holds($for, $normalised)) {
            return array_values(array_filter($violations, static fn (Violation $violation): bool => $violation->code !== 'reserved_word'));
        }

        return $violations;
    }

    /**
     * Policies and availability for a candidate, as the account `$for` would see them. With
     * `$suggest` above zero and a candidate that does not pass, up to that many free alternatives
     * built from the candidate come back on the result, so a form needs one request, not two.
     */
    public function check(string $candidate, ?Authenticatable $for = null, ?string $profile = null, int $suggest = 0): UsernameCheck
    {
        $normalised = $this->profiles->get($profile)->normalise($candidate);

        $check = new UsernameCheck(
            $normalised,
            $this->violations($normalised, $for, $profile),
            $this->availability->check($normalised, $for),
        );

        if ($suggest < 1 || $check->passes()) {
            return $check;
        }

        return new UsernameCheck(
            $check->normalised,
            $check->violations,
            $check->availability,
            $this->generator->suggest(new GenerationInput(seed: $normalised), $suggest, $profile, null, $for),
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
