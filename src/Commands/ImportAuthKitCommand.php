<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\DatabaseManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Support\Confusables;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Username\Models\UsernameHistory;
use Simtabi\Laranail\Username\Contracts\TenantResolver;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Copy `laranail/authkit`'s username history into this package's table, before switching the
 * adapter on, so no handle authkit was holding back is released by the switch.
 *
 * authkit keys its rows by a digest of the account, so each account's digest is recomputed with
 * authkit's own `AccountKey` and its rows looked up; a row whose account no longer exists cannot
 * be matched and is left behind, and counted. Safe to run twice: a release already copied (same
 * account, handle and instant) is skipped. authkit's table is read and never changed.
 */
final class ImportAuthKitCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::username.import-authkit
        {--model= : The account model; the application auth provider\'s model when omitted}
        {--guard= : The guard authkit keyed its accounts under; its own configured guard when omitted}
        {--dry-run : Count what would be copied and copy nothing}';

    protected $description = 'Copy laranail/authkit\'s released usernames into this package\'s history.';

    public function handle(DatabaseManager $db, TenantResolver $tenants): int
    {
        $keys = 'Simtabi\\Laranail\\AuthKit\\Support\\AccountKey';

        if (! class_exists($keys)) {
            $this->error('laranail/authkit is not installed.');

            return self::FAILURE;
        }

        $model = $this->option('model') ?? config('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            $this->error('No Eloquent user model: pass --model, or set auth.providers.users.model.');

            return self::FAILURE;
        }

        $guard = $this->option('guard');
        $guard = is_string($guard) && $guard !== '' ? $guard : config('laranail.authkit.guard', 'web');
        $table = config('laranail.authkit.usernames.table', 'authkit_username_history');
        $connection = config('laranail.authkit.usernames.connection');
        $source = $db->connection(is_string($connection) ? $connection : null);

        if (! is_string($table) || ! is_string($guard) || ! $source->getSchemaBuilder()->hasTable($table)) {
            $this->error('authkit has no username history table to read.');

            return self::FAILURE;
        }

        $accountKey = app($keys);
        $dry = $this->option('dry-run') === true;
        $copied = 0;
        $skipped = 0;
        $accounts = 0;

        foreach ($model::query()->lazyById() as $user) {
            if (! $user instanceof Authenticatable) {
                continue;
            }

            $accounts++;
            $rows = $source->table($table)->where('account_key', $accountKey->for($user, $guard))->get();

            foreach ($rows as $row) {
                $username = Username::normalise(Username::text($row->username));
                $releasedAt = CarbonImmutable::createFromTimestamp((int) Username::text($row->released_at));

                $exists = UsernameHistory::query()
                    ->where('user_type', $user->getMorphClass())
                    ->where('user_id', $user->getAuthIdentifier())
                    ->where('username', $username)
                    ->where('released_at', $releasedAt)
                    ->exists();

                if ($exists || $username === '') {
                    $skipped++;

                    continue;
                }

                $copied++;

                if (! $dry) {
                    UsernameHistory::query()->create([
                        'user_type'   => $user->getMorphClass(),
                        'user_id'     => $user->getAuthIdentifier(),
                        'username'    => $username,
                        'tenant_id'   => $tenants->currentTenantId($user),
                        'released_at' => $releasedAt,
                        'skeleton'    => config('laranail.username.confusables.enabled', true) === true ? Confusables::skeleton($username) : null,
                    ]);
                }
            }
        }

        $total = $source->table($table)->count();
        $verb = $dry ? 'Would copy' : 'Copied';
        $this->info("{$verb} {$copied} release" . ($copied === 1 ? '' : 's') . " for {$accounts} account" . ($accounts === 1 ? '' : 's') . "; skipped {$skipped} already present; {$total} rows in authkit's table.");

        if ($total > $copied + $skipped) {
            $this->warn(($total - $copied - $skipped) . ' authkit row(s) belong to accounts that no longer exist and were not copied.');
        }

        return self::SUCCESS;
    }
}
