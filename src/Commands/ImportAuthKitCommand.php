<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Commands;

use Throwable;
use DateTimeInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\DatabaseManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Support\UsernameRelease;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryStore;
use Simtabi\Laranail\Username\Contracts\UsernameHistoryImport;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Copy `laranail/authkit`'s username history into this package, before switching the adapter on,
 * so an account keeps its cooldown and no handle authkit was holding back is released by the switch.
 *
 * **A dry run unless `--apply`.** The same planning code runs either way, so the counts agree.
 *
 * Per account it writes the released handles, each with its original instant, and, when the account
 * has no state row, one stamped with when its current handle was chosen: authkit's `username_set_at`
 * on the account when it holds one (what authkit's own cooldown ran from), else the newest release.
 * Either way the cooldown carries over, including for an account that never released a handle. Every change is `Chosen`, as the adapter records them (authkit's
 * only writer is the holder). No handle is invented: the current handle stays in the users table
 * and a row with no readable handle or instant is skipped and counted.
 *
 * authkit keys its rows by a digest of the account, recomputed here with authkit's own
 * `AccountKey`; a row whose account no longer exists cannot be matched and is left behind. Accounts
 * are read in chunks by key, so a stopped run resumes with `--after`; a rerun changes nothing it
 * already wrote. authkit's table is only read, and nothing is pruned: `prune` does that afterwards.
 */
final class ImportAuthKitCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::username.import-authkit
        {--model= : The account model; the application auth provider\'s model when omitted}
        {--guard= : The guard authkit keyed its accounts under; its own configured guard when omitted}
        {--apply : Write the import; without it nothing is written}
        {--chunk=500 : Accounts read per chunk}
        {--after= : Resume after this account key, as a stopped run printed it}
        {--dry-run : Deprecated, and the default; accepted so an older command line keeps working}';

    protected $description = 'Copy laranail/authkit\'s username history into this package (a dry run unless --apply).';

    public function handle(DatabaseManager $db, UsernameHistoryStore $store): int
    {
        $keys = 'Simtabi\\Laranail\\AuthKit\\Support\\AccountKey';
        $apply = $this->option('apply') === true;

        if (! class_exists($keys)) {
            $this->error('laranail/authkit is not installed.');

            return self::FAILURE;
        }

        if ($apply && $this->option('dry-run') === true) {
            $this->error('--apply and --dry-run contradict each other: pass one.');

            return self::FAILURE;
        }

        if (! $store instanceof UsernameHistoryImport) {
            $this->error('The bound username store cannot import: it does not implement ' . UsernameHistoryImport::class . '.');

            return self::FAILURE;
        }

        $model = $this->option('model') ?? config('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            $this->error('No Eloquent user model: pass --model, or set auth.providers.users.model.');

            return self::FAILURE;
        }

        $chunk = filter_var($this->option('chunk'), FILTER_VALIDATE_INT);

        if (! is_int($chunk) || $chunk < 1) {
            $this->error('--chunk must be a whole number of at least 1.');

            return self::FAILURE;
        }

        $guard = $this->option('guard');
        $guard = is_string($guard) && $guard !== '' ? $guard : config('laranail.authkit.guard', 'web');
        $table = config('laranail.authkit.usernames.table', 'authkit_username_history');
        $connection = config('laranail.authkit.usernames.connection');
        $source = $db->connection(is_string($connection) ? $connection : null);

        if (! is_string($table) || ! is_string($guard)) {
            $this->error('authkit\'s username table or guard is not configured as a string.');

            return self::FAILURE;
        }

        if (! $source->getSchemaBuilder()->hasTable($table)) {
            $this->error("authkit's username history table [{$table}] does not exist, so there is nothing to import. Run authkit's migration, or set laranail.authkit.usernames.table to the right name.");

            return self::FAILURE;
        }

        $accountKey = $this->laravel->make($keys);
        $after = $this->option('after');
        $total = $source->table($table)->count();
        $count = [
            'accounts'     => 0, 'read' => 0, 'imported' => 0, 'present' => 0,
            'empty_handle' => 0, 'bad_time' => 0, 'states' => 0,
        ];
        $last = is_string($after) && $after !== '' ? $after : null;

        try {
            $model::query()
                ->when($last !== null, fn ($query) => $query->where((new $model)->getKeyName(), '>', $last))
                ->chunkById($chunk, function (Collection $users) use (&$count, &$last, $accountKey, $guard, $source, $table, $store, $apply): void {
                    $byKey = [];

                    foreach ($users as $user) {
                        if ($user instanceof Authenticatable && $user instanceof Model) {
                            $byKey[$accountKey->for($user, $guard)] = $user;
                        }
                    }

                    $rows = $byKey === []
                        ? collect()
                        : $source->table($table)->whereIn('account_key', array_keys($byKey))->orderBy('released_at')->orderBy('id')->get()->groupBy('account_key');

                    foreach ($byKey as $key => $user) {
                        $count['accounts']++;
                        $releases = [];
                        $setAt = null;

                        foreach ($rows->get($key, []) as $row) {
                            $count['read']++;
                            $username = Username::normalise(Username::text($row->username));
                            $stamp = Username::text($row->released_at);

                            if ($username === '') {
                                $count['empty_handle']++;

                                continue;
                            }

                            if (! ctype_digit($stamp)) {
                                $count['bad_time']++;

                                continue;
                            }

                            $releasedAt = CarbonImmutable::createFromTimestamp((int) $stamp);
                            // The handle was in use from the moment the one before it was released.
                            $releases[] = new UsernameRelease($username, $releasedAt, $setAt, UsernameOrigin::Chosen);
                            $setAt = $releasedAt;
                        }

                        $plan = $store->planImport($user, $releases, $this->chosenAt($user->getAttribute('username_set_at')));
                        $count['imported'] += count($plan->write);
                        $count['present'] += $plan->present;
                        $count['states'] += $plan->stateSetAt instanceof CarbonImmutable ? 1 : 0;

                        if ($apply) {
                            $store->applyImport($user, $plan);
                        }
                    }

                    $last = Username::text($users->last()?->getKey());
                });
        } catch (Throwable $exception) {
            $this->error('Stopped: ' . $exception->getMessage());
            $this->line($last === null ? 'Nothing was completed; rerun to start again.' : "Resume with --after={$last}");

            return self::FAILURE;
        }

        $this->report($apply, $total, $count);

        return self::SUCCESS;
    }

    /** authkit's `username_set_at` on the account, when the column exists and holds a readable instant. */
    private function chosenAt(mixed $value): ?CarbonImmutable
    {
        return is_string($value) || $value instanceof DateTimeInterface ? CarbonImmutable::make($value) : null;
    }

    /** @param array<string, int> $count */
    private function report(bool $apply, int $total, array $count): void
    {
        $this->info($apply ? 'Imported from authkit.' : 'Dry run: nothing was written. Pass --apply to write it.');
        $this->table(['', 'Rows'], [
            ["authkit's table (denominator)", $total],
            ['matched to accounts in this run', $count['read']],
            [$apply ? 'imported' : 'would import', $count['imported']],
            ['skipped: already present', $count['present']],
            ['skipped: empty handle', $count['empty_handle']],
            ['skipped: unreadable time', $count['bad_time']],
            ['not matched to an account in this run', $total - $count['read']],
        ]);
        $this->line(($apply ? 'State rows created: ' : 'State rows that would be created: ') . $count['states'] . ", across {$count['accounts']} account(s) scanned.");

        if ($total - $count['read'] > 0) {
            $this->warn(($total - $count['read']) . ' row(s) were not matched: accounts that no longer exist, or (with --after) accounts before the resume point.');
        }
    }
}
