<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Contracts\UsernameReservations;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Keep-N pruning as a schedulable command. The store already prunes inline on every release, so
 * this is the sweep for history written before the package, imported data, or a lowered keep.
 *
 * It never removes a release still inside the reserve window: pruning must not hand a handle back
 * early.
 */
final class PruneCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::username.prune
        {--user= : Prune one user by id; omit for all}
        {--keep= : Override the configured keep-N}
        {--model= : The user model to prune; defaults to the application auth provider\'s model}';

    protected $description = 'Trim released usernames to the newest keep-N per account, sparing reserved handles.';

    public function handle(UsernameHistoryStore $store): int
    {
        $model = $this->option('model') ?? config('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            $this->error('No Eloquent user model: pass --model, or set auth.providers.users.model.');

            return self::FAILURE;
        }

        $keepOption = $this->option('keep');
        $configured = config('laranail.username.keep', 10);
        $keep = is_numeric($keepOption) ? (int) $keepOption : (is_int($configured) ? $configured : 10);

        $removed = 0;
        $users = 0;

        $query = $model::query();

        if (is_numeric($this->option('user'))) {
            $query->whereKey((int) $this->option('user'));
        }

        foreach ($query->lazyById() as $user) {
            if (! $user instanceof Authenticatable) {
                continue;
            }

            $removed += $store->prune($user, $keep);
            $users++;
        }

        // Holds kept for deleted accounts have no account left to prune them through.
        $holds = $store instanceof UsernameReservations ? $store->sweepExpiredHolds() : 0;

        if ($holds > 0) {
            $this->info("Swept {$holds} expired hold" . ($holds === 1 ? '' : 's') . ' kept for deleted accounts.');
        }

        $this->info("Pruned {$removed} entr" . ($removed === 1 ? 'y' : 'ies') . " across {$users} user" . ($users === 1 ? '' : 's') . ", keeping {$keep} per user.");

        return self::SUCCESS;
    }
}
