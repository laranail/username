<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Commands;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\UsernameManager;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Console\Tools\Commands\Command;
use Simtabi\Laranail\Console\Tools\Commands\Concerns\SupportsNamespacedNames;

/** Approve, or revoke, an account's claim on a reserved name. The claim lifts the reserved-word refusal only. */
final class ClaimCommand extends Command
{
    use SupportsNamespacedNames;

    protected $signature = 'laranail::username.claim
        {username : The reserved name}
        {user : The account id}
        {--model= : The account model; the application auth provider\'s model when omitted}
        {--reason= : Why the claim is approved, kept with it}
        {--revoke : Remove the claim instead}';

    protected $description = 'Let one account hold a name the profile reserves, or take that permission back.';

    public function handle(UsernameManager $manager): int
    {
        $model = $this->option('model') ?? config('auth.providers.users.model');

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            $this->error('No Eloquent user model: pass --model, or set auth.providers.users.model.');

            return self::FAILURE;
        }

        $user = $model::query()->find($this->argumentText('user'));

        if (! $user instanceof Authenticatable) {
            $this->error('No such account.');

            return self::FAILURE;
        }

        $username = $this->argumentText('username');

        if ($this->option('revoke') === true) {
            $removed = $manager->claims()->revoke($user, $username);
            $this->info($removed === 0 ? 'There was no such claim.' : "Revoked the claim on [{$username}].");

            return self::SUCCESS;
        }

        $reason = $this->option('reason');
        $manager->claims()->grant($user, $username, is_string($reason) && $reason !== '' ? $reason : null);
        $this->info("Account {$this->argumentText('user')} may now hold [{$username}] even though it is reserved.");

        return self::SUCCESS;
    }

    private function argumentText(string $name): string
    {
        $value = $this->argument($name);

        return Username::text($value);
    }
}
