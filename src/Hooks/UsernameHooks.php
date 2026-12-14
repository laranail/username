<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Hooks;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Support\UsernameChange;
use Simtabi\Laranail\Username\Generation\GenerationInput;
use Simtabi\Laranail\Username\Jobs\RewriteUsernameReferences;
use Simtabi\Laranail\Username\Contracts\RewritesUsernameReferences;

/**
 * Code an application attaches to the username lifecycle, without a listener class:
 *
 *     $hooks->beforeChange(fn (UsernameChange $c) => $c->to !== 'root');          // false vetoes
 *     $hooks->afterChange(fn (UsernameChange $c) => $search->reindex($c->account));
 *     $hooks->afterGenerate(fn (string $username, GenerationInput $in) => ...);
 *
 * Hooks run in registration order. A before hook runs inside `changeUsername()` only, once the
 * built-in checks have passed, so it sees a change that would otherwise succeed; it vetoes by
 * returning `false` or throwing `UsernameChangeRefused`. An after hook runs once the change is
 * written; one that throws does not undo it. Registered in a service provider's `boot()`, which
 * is process-lifetime, so nothing here is per-request state.
 */
final class UsernameHooks
{
    /** @var list<Closure(UsernameChange): mixed> */
    private array $before = [];

    /** @var list<Closure(UsernameChange): mixed> */
    private array $after = [];

    /** @var list<Closure(string, GenerationInput): mixed> */
    private array $generated = [];

    /** @param Closure(UsernameChange): mixed $hook */
    public function beforeChange(Closure $hook): void
    {
        $this->before[] = $hook;
    }

    /** @param Closure(UsernameChange): mixed $hook */
    public function afterChange(Closure $hook): void
    {
        $this->after[] = $hook;
    }

    /**
     * Have a rewriter follow every rename that changes more than case. Queued unless `$queued` is
     * false; the queued job carries the handles, because the rewriter needs them.
     *
     * @param class-string<RewritesUsernameReferences> $rewriter
     */
    public function rewriteReferences(string $rewriter, bool $queued = true): void
    {
        $this->afterChange(function (UsernameChange $change) use ($rewriter, $queued): void {
            if ($change->from === null || Username::normalise($change->from) === Username::normalise($change->to)) {
                return;
            }

            $type = $change->account instanceof Model ? $change->account->getMorphClass() : $change->account::class;
            $job = new RewriteUsernameReferences($rewriter, $type, Username::text($change->account->getAuthIdentifier()), $change->from, $change->to);

            $queued ? dispatch($job) : dispatch_sync($job);
        });
    }

    /** @param Closure(string, GenerationInput): mixed $hook */
    public function afterGenerate(Closure $hook): void
    {
        $this->generated[] = $hook;
    }

    /** @return bool false when a hook vetoed */
    public function runBefore(UsernameChange $change): bool
    {
        foreach ($this->before as $hook) {
            if ($hook($change) === false) {
                return false;
            }
        }

        return true;
    }

    public function runAfter(UsernameChange $change): void
    {
        foreach ($this->after as $hook) {
            $hook($change);
        }
    }

    public function runGenerated(string $username, GenerationInput $input): void
    {
        foreach ($this->generated as $hook) {
            $hook($username, $input);
        }
    }
}
