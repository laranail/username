<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Username\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\Response;
use Simtabi\Laranail\Username\Support\Username;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

/**
 * Sends a visitor who arrived by a handle the account has since released to the account's current
 * address, with a 301. Use it on a route whose parameter binds a model through its username
 * (`/@{user:username}`) and whose model returns true from `usernameFollowsRenames()`:
 *
 *     Route::get('/@{user:username}', ...)->name('profile')->middleware('laranail-username-redirect:user');
 *
 * The route must be named, because the new address is built from the route name. Without a name,
 * or when the visitor used the current handle, the request goes through untouched. A case
 * difference alone is not a rename and is not redirected.
 */
final class RedirectFormerUsername
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string $parameter = 'user'): Response
    {
        $route = $request->route();
        $name = $route?->getName();
        $bound = $route?->parameter($parameter);

        if ($route === null || ! is_string($name) || ! $bound instanceof Model || ! $bound instanceof UsernameHolder) {
            return $next($request);
        }

        $typed = $route->originalParameter($parameter);
        $current = $bound->getAttribute($bound->usernameColumn());

        if (! is_string($typed) || ! is_string($current) || Username::normalise($typed) === Username::normalise($current)) {
            return $next($request);
        }

        $parameters = array_merge($route->originalParameters(), [$parameter => $current]);

        // The query string is appended after the route builds its path, never merged into the route
        // parameters: a `?user=` in the visitor's link would otherwise replace the handle.
        $target = route($name, $parameters);
        $query = $request->getQueryString();

        return new RedirectResponse($query === null || $query === '' ? $target : $target . '?' . $query, 301);
    }
}
