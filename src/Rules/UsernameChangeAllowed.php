<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Rules;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Validation\ValidationRule;
use Simtabi\Laranail\UsernameHistory\Support\Username;
use Simtabi\Laranail\UsernameHistory\Contracts\UsernameStateStore;

/**
 * Refuses a username change made sooner than `change_every_days` allows.
 *
 * Passes a value that is the account's current username (a form re-submitted unchanged is not a
 * change, and neither is a change of case alone). A validation rule rather than only an exception
 * from `changeUsername()`, so the form shows the reason beside the field the reader just typed in.
 */
final readonly class UsernameChangeAllowed implements ValidationRule
{
    public function __construct(
        private Authenticatable $user,
        private ?string $message = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || trim($value) === '') {
            return;
        }

        if (Username::normalise($value) === Username::normalise($this->current())) {
            return;
        }

        $allowedAt = app(UsernameStateStore::class)->snapshot($this->user)->changeAllowedAt;

        if ($allowedAt !== null) {
            $fail($this->message ?? 'laranail/username-history::messages.too_soon')
                ->translate(['date' => $allowedAt->diffForHumans()]);
        }
    }

    private function current(): string
    {
        $column = method_exists($this->user, 'usernameColumn') ? $this->user->usernameColumn() : 'username';
        $value = $this->user instanceof \Illuminate\Database\Eloquent\Model && is_string($column)
            ? $this->user->getAttribute($column)
            : null;

        return is_string($value) ? $value : '';
    }
}
