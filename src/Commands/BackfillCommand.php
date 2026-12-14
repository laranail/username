<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Commands;

use DateTimeInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\Confusables;
use Simtabi\Laranail\Username\Models\UsernameState;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Username\Support\UsernameOrigin;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;
use Simtabi\Laranail\Username\Contracts\UsernameStateStore;
use Simtabi\Laranail\Username\Support\UsernameChangeContext;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/**
 * Bring accounts that existed before the package up to date: a state row for an account with a
 * username and none, and the lookalike skeleton for a state row without one. Without it, an older
 * account's handle is invisible to the lookalike check and has no `set_at` for the cooldown.
 *
 * Safe to run twice: an account already complete is left alone. The origin defaults to
 * `generated`, so no account starts a cooldown it never chose.
 */
final class BackfillCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::username.backfill
        {--model= : The account model; the application auth provider\'s model when omitted}
        {--origin=generated : How to record the existing usernames: chosen, generated or admin}
        {--dry-run : Count what would change and change nothing}';

    protected $description = 'Give accounts that predate the package a state row and a lookalike skeleton.';

    public function handle(UsernameStateStore $store): int
    {
        $model = $this->option('model') ?? config('auth.providers.users.model');
        $origin = UsernameOrigin::tryParse($this->option('origin'));

        if (! is_string($model) || ! is_subclass_of($model, Model::class) || ! is_subclass_of($model, UsernameHolder::class)) {
            $this->error('No username model: pass --model, or set auth.providers.users.model to one that uses HasUsername.');

            return self::FAILURE;
        }

        if (! $origin instanceof UsernameOrigin) {
            $this->error('The origin must be chosen, generated or admin.');

            return self::FAILURE;
        }

        $dry = $this->option('dry-run') === true;
        $created = 0;
        $skeletons = 0;
        $scanned = 0;

        foreach ($model::query()->lazyById() as $user) {
            if (! $user instanceof Authenticatable || ! $user instanceof UsernameHolder) {
                continue;
            }

            $handle = $user->getAttribute($user->usernameColumn());

            if (! is_string($handle) || trim($handle) === '') {
                continue;
            }

            $scanned++;
            $state = UsernameState::query()
                ->where('user_type', $user->getMorphClass())
                ->where('user_id', $user->getAuthIdentifier())
                ->first();

            if (! $state instanceof UsernameState) {
                $created++;

                if (! $dry) {
                    $store->usernameChanged(
                        $user,
                        null,
                        $origin,
                        $this->at($user->getAttribute('created_at')),
                        new UsernameChangeContext(incoming: $handle),
                    );
                }

                continue;
            }

            if ($state->getAttribute('skeleton') === null) {
                $skeletons++;

                if (! $dry) {
                    $state->forceFill(['skeleton' => Confusables::skeleton($handle)])->save();
                }
            }
        }

        $verb = $dry ? 'Would create' : 'Created';
        $this->info("{$verb} {$created} state row" . ($created === 1 ? '' : 's') . " and fill {$skeletons} skeleton" . ($skeletons === 1 ? '' : 's') . ", across {$scanned} account" . ($scanned === 1 ? '' : 's') . ' with a username.');

        return self::SUCCESS;
    }

    private function at(mixed $created): CarbonImmutable
    {
        return $created instanceof DateTimeInterface ? CarbonImmutable::instance($created) : now()->toImmutable();
    }
}
