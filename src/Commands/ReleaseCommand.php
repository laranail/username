<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Commands;

use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Contracts\UsernameReservations;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * An administrator freeing a reserved handle at once, for a legitimate owner who gave it up by
 * mistake. It removes the releases of that exact handle and nothing else; a live holder keeps it.
 */
final class ReleaseCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::username.release
        {username : The reserved handle to free}
        {--force : Do not ask for confirmation}';

    protected $description = 'Free a handle that is reserved by a recent release, ahead of the reserve window.';

    public function handle(UsernameHistoryStore $store): int
    {
        if (! $store instanceof UsernameReservations) {
            $this->error('The bound username store cannot free a handle: it does not implement ' . UsernameReservations::class . '.');

            return self::FAILURE;
        }

        $username = $this->argumentText('username');

        if ($this->option('force') !== true && ! $this->confirm("Free [{$username}] for anyone to take? Its reserve window ends now and the release cannot be restored.")) {
            return self::FAILURE;
        }

        $removed = $store->freeHandle($username);

        $this->info($removed === 0 ? "[{$username}] was not reserved." : "Freed [{$username}]: removed {$removed} release" . ($removed === 1 ? '' : 's') . '.');

        return self::SUCCESS;
    }

    private function argumentText(string $name): string
    {
        $value = $this->argument($name);

        return Username::text($value);
    }
}
