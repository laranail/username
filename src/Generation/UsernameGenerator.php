<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Generation;

use Generator;
use Random\Randomizer;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Hooks\UsernameHooks;
use Simtabi\Laranail\Username\Styles\StyleRegistry;
use Simtabi\Laranail\Username\Builder\ProfileRegistry;
use Simtabi\Laranail\Username\Builder\UsernameProfile;
use Simtabi\Laranail\Username\Events\UsernameGenerated;
use Simtabi\Laranail\Username\Availability\UsernameAvailability;

/**
 * Turns a name, an email or nothing into a handle that passes the profile's policies and is free.
 *
 * Each candidate the style proposes is fitted to the length limit, checked against the policies and
 * then against availability; the first that passes is returned. The attempt budget
 * (`generation.max_attempts`) ends a style that never runs dry. Randomness is the injected
 * `Random\Randomizer`, so a seeded one makes generation reproducible in a test.
 */
final readonly class UsernameGenerator
{
    private const FALLBACK_STYLE = 'words';

    public function __construct(
        private ProfileRegistry $profiles,
        private StyleRegistry $styles,
        private UsernameAvailability $availability,
        private UsernameHooks $hooks,
        private Dispatcher $events,
        private Repository $config,
        private Randomizer $random,
    ) {}

    /** @throws UsernameGenerationFailed */
    public function generate(GenerationInput $input, ?string $profile = null, ?string $style = null, ?Authenticatable $for = null): string
    {
        $profile = $this->profiles->get($profile);
        $style ??= $profile->style;

        $proposed = 0;

        foreach ($this->candidates($input, $profile, $style, $for, $this->budget(), $proposed) as $username) {
            return $this->generated($username, $input, $profile, $style);
        }

        // A style that proposed nothing at all (a name style given no name and no email) hands over
        // to word pairs rather than failing an account that simply has no personal details. A style
        // whose proposals all failed is a different case and fails honestly.
        if ($proposed === 0 && $style !== self::FALLBACK_STYLE) {
            $ignored = 0;

            foreach ($this->candidates($input, $profile, self::FALLBACK_STYLE, $for, $this->budget(), $ignored) as $username) {
                return $this->generated($username, $input, $profile, self::FALLBACK_STYLE);
            }
        }

        throw UsernameGenerationFailed::afterAttempts($this->budget(), $profile->name, $style);
    }

    /**
     * Up to `$count` distinct, valid, free handles; fewer when the budget runs out first.
     *
     * @return list<string>
     */
    public function suggest(GenerationInput $input, int $count = 5, ?string $profile = null, ?string $style = null, ?Authenticatable $for = null): array
    {
        $profile = $this->profiles->get($profile);
        $found = [];

        $proposed = 0;

        foreach ($this->candidates($input, $profile, $style ?? $profile->style, $for, $this->budget() * max(1, $count), $proposed) as $username) {
            $found[$username] = $username;

            if (count($found) >= $count) {
                break;
            }
        }

        return array_values($found);
    }

    private function generated(string $username, GenerationInput $input, UsernameProfile $profile, string $style): string
    {
        $this->hooks->runGenerated($username, $input);
        $this->events->dispatch(new UsernameGenerated($profile->name, $style));

        return $username;
    }

    /**
     * @param int $proposed set to how many raw candidates the style offered, so a caller can tell
     *                      "proposed nothing" from "everything proposed failed"
     *
     * @return Generator<int, string>
     */
    private function candidates(GenerationInput $input, UsernameProfile $profile, string $style, ?Authenticatable $for, int $budget, int &$proposed): Generator
    {
        foreach ($this->styles->get($style)->candidates($input, $profile->separator, $this->random) as $raw) {
            if (++$proposed > $budget) {
                return;
            }

            $candidate = $profile->normalise($profile->fit($raw));

            if ($profile->violations($candidate) === [] && $this->availability->check($candidate, $for)->isAvailable()) {
                yield $candidate;
            }
        }
    }

    private function budget(): int
    {
        $configured = $this->config->get('laranail.username.generation.max_attempts', 25);

        return is_int($configured) && $configured > 0 ? $configured : 25;
    }
}
