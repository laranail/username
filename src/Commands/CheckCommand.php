<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Commands;

use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Support\Violation;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/** What the package says about a handle, from a terminal: for support staff and for debugging a refusal. */
final class CheckCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::username.check
        {username : The handle to check}
        {--profile= : The profile to check against; the default one when omitted}
        {--suggest=0 : How many free alternatives to offer}';

    protected $description = 'Report whether a username passes the profile and is free, and why not.';

    public function handle(UsernameManager $manager): int
    {
        $profile = $this->option('profile');
        $suggest = $this->option('suggest');

        $check = $manager->check(
            $this->argumentText('username'),
            null,
            is_string($profile) && $profile !== '' ? $profile : null,
            is_numeric($suggest) ? max(0, (int) $suggest) : 0,
        );

        $this->line('Stored form:   ' . $check->normalised);
        $this->line('Availability:  ' . $check->availability->name);
        $this->line('Violations:    ' . ($check->violations === [] ? 'none' : implode(', ', array_map(static fn (Violation $violation): string => $violation->code, $check->violations))));

        if ($check->suggestions !== []) {
            $this->line('Alternatives:  ' . implode(', ', $check->suggestions));
        }

        return $check->passes() ? self::SUCCESS : self::FAILURE;
    }

    private function argumentText(string $name): string
    {
        $value = $this->argument($name);

        return Username::text($value);
    }
}
