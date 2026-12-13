<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Rules;

use Closure;
use Throwable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameHistoryStore;

/**
 * Refuses a username another account released inside the reserve window.
 *
 * Uniqueness against the live column is the database's job and `Rule::unique` already asks it. This
 * is the other half: a handle somebody gave up last week still points at them in other people's
 * links, screenshots and memories, so handing it to a stranger immediately is an impersonation
 * surface the uniqueness constraint cannot see.
 *
 * **The account is passed, never resolved.** On a registration pass nothing: nobody has an earlier
 * handle to take back. On a profile form pass `$request->user()`, and the account's own earlier
 * handles are allowed. Resolving `Auth::user()` here would be wrong for an administrator creating
 * somebody else's account, where it would quietly exempt the administrator's own old handles.
 *
 * A store failure FAILS CLOSED by default, as the password reuse rule does: handing out a handle
 * because a table was unreachable is the worse error. `on_store_error => 'degrade'` opts into
 * availability.
 */
final readonly class UsernameNotReserved implements ValidationRule
{
    public function __construct(
        private ?Authenticatable $user = null,
        private ?string $message = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        try {
            $held = app(UsernameHistoryStore::class)->heldByAnother($value, $this->user);
        } catch (Throwable $exception) {
            if (config('laranail.username-history.on_store_error') === 'degrade') {
                report($exception);

                return;
            }

            $fail('laranail/username-history::messages.unavailable')->translate();

            return;
        }

        if ($held) {
            $fail($this->message ?? 'laranail/username-history::messages.reserved')->translate();
        }
    }
}
