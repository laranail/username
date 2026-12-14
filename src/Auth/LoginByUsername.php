<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Auth;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

/**
 * Sign in with a username, or an email address, and a password. For Fortify:
 *
 *     Fortify::authenticateUsing(app(LoginByUsername::class)->for(User::class));
 *
 * It matches the CURRENT username only. A handle an account released is never a way in: it may now
 * belong to nobody, or to somebody else after the reserve window, and signing in as the previous
 * holder of a name would be the account takeover the window exists to prevent.
 *
 * The same message follows every failure, and the hasher runs even when no account matched, so a
 * missing account costs about what a wrong password does.
 */
final readonly class LoginByUsername
{
    public function __construct(private Hasher $hasher) {}

    /**
     * @param class-string<Model&UsernameHolder> $model
     *
     * @return Closure(Request): ?Authenticatable
     */
    public function for(string $model, string $field = 'username', string $password = 'password', bool $allowEmail = true): Closure
    {
        return fn (Request $request): ?Authenticatable => $this->attempt($model, $request->input($field), $request->input($password), $allowEmail);
    }

    /** @param class-string<Model&UsernameHolder> $model */
    public function attempt(string $model, mixed $identifier, mixed $password, bool $allowEmail = true): ?Authenticatable
    {
        if (! is_string($identifier) || ! is_string($password) || trim($identifier) === '') {
            return null;
        }

        $user = $model::query()->whereUsername(Username::normalise($identifier))->first();

        if ($user === null && $allowEmail && str_contains($identifier, '@')) {
            $user = $model::query()->where('email', trim($identifier))->first();
        }

        $hash = $user instanceof Authenticatable ? $user->getAuthPassword() : null;

        // A real comparison either way, so the two failures take the same time.
        $matches = $this->hasher->check($password, is_string($hash) && $hash !== '' ? $hash : $this->decoy());

        return $user instanceof Authenticatable && is_string($hash) && $hash !== '' && $matches ? $user : null;
    }

    private function decoy(): string
    {
        return $this->hasher->make(Str::random(32));
    }
}
