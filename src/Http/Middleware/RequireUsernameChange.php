<?php

declare(strict_types=1);

namespace Simtabi\Laranail\UsernameHistory\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds an account whose username change has been forced (`requireUsernameChange()`) at the form
 * that satisfies it, the way a forced password change is held at the password form.
 *
 * A browser request goes to `change_required.redirect_route` when one is configured, and that route
 * (and any `<route>.*` beneath it) is let through so the form and its submission are reachable.
 * Everything else, and every JSON request, gets `428 Precondition Required` with the reason, so an
 * API client can tell "do this first" from "no".
 *
 * An account without the trait, and a guest, pass: whether to be signed in is another middleware's
 * question.
 */
final class RequireUsernameChange
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! is_object($user) || ! method_exists($user, 'usernameChangeRequired') || $user->usernameChangeRequired() !== true) {
            return $next($request);
        }

        $route = config('laranail.username-history.change_required.redirect_route');

        if (is_string($route) && $route !== '') {
            if ($request->routeIs($route, $route . '.*')) {
                return $next($request);
            }

            if (! $request->expectsJson()) {
                return new RedirectResponse(route($route));
            }
        }

        abort(428, __('laranail/username-history::messages.change_required'));
    }
}
