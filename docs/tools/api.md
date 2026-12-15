# REST API

Availability and suggestions for a sign-up form, and the signed-in account's own username.
Off by default.

```php
// config/laranail-username.php  (or LARANAIL_USERNAME_API=true)
'api' => [
    'enabled'          => true,
    'prefix'           => 'api/username',
    'guest_middleware' => ['api', 'throttle:20,1'],
    'middleware'       => ['api', 'auth:sanctum'],
],
```

The account model implements `Contracts\UsernameHolder` (the trait supplies every method) for the
`me` routes. Routes are named `laranail-username.*`.

| Method and path | Name | Who | Does |
|---|---|---|---|
| `GET /availability?username=` | `availability` | anyone | policy violations and whether it is free |
| `GET /suggestions?name=&email=&count=` | `suggestions` | anyone | up to 10 free handles |
| `GET /me` | `show` | the account | current handle, `set_at`, `origin`, `change_allowed_at`, `change_required` |
| `PUT /me` | `update` | the account | change it; body `{"username": "..."}` |
| `GET /me/history` | `history` | the account | the handles it released, newest first |

## Examples

```
GET /api/username/availability?username=Admin
200 {"data": {"username": "admin", "available": false,
              "violations": [{"code": "reserved_word", "message": "That username is reserved."}]}}

PUT /api/username/me   {"username": "esi"}
422 {"message": "...", "errors": {"username": ["The username can be changed again 2026-12-20T02:44:09+00:00."]}}
```

## What it keeps back

- **Taken and reserved are one answer.** `available: false` and no violation distinguishes them, so
  the endpoint is not a way to learn who released which handle.
- **The guest routes are an enumeration oracle by nature.** Keep `guest_middleware` throttled, and
  put a challenge in front of it ([below](#putting-a-challenge-in-front-of-the-guest-routes)).
- **No other account's data.** The `me` routes read the authenticated account only; there is no id
  in any path. Admin renames are a model call (`changeUsername($name, UsernameOrigin::Admin)`), not
  an endpoint.
- **An account that does not implement `UsernameHolder` gets 403**, not a half answer.

A change made here validates the profile and availability first, then writes through
`changeUsername()`, so the cooldown, the reserve window, hooks and alerts all apply. A refusal that
only the write can detect (the cooldown, a race for the handle) comes back as the same 422 shape.

## Swapping pieces

The controllers are thin: resolve, delegate, render. The logic is in `Api\Actions\*`, the input in
`Api\Requests\*` (each with `toData()`), and the output in `Api\Resources\*`. Bind your own, or
register your own routes against the same actions and leave `api.enabled` off.

## Putting a challenge in front of the guest routes

`api.guest_rules` adds validation rules to both guest routes, keyed by input field. With
[laranail/captcha](https://github.com/laranail/captcha) installed:

```php
'api' => ['guest_rules' => ['captcha' => ['laranail_captcha']]],
```

The rule is implicit, so a request that omits the field fails rather than skipping the check. The
package depends on no provider: any rule that Laravel's validator accepts works. The built-in fields
(`username`, `suggest`, `name`, `email`, `count`) cannot be replaced from config. The account routes
are not affected, since they sit behind `auth`.

## Anti-enumeration and suggestions

The guest routes sit behind the registered `laranail-username` limiter (`api.limits`: one budget per address, one per signed-in account, an optional total, so a sweep over many addresses still ends). `api.min_response_ms` pads each availability answer so a taken and a free handle take equally long.

`GET /availability?username=…&suggest=3` (0 to 5) adds `data.suggestions`, free handles that pass the profile, to a refusal; without `suggest` the key is absent.

---

[← Docs index](../../README.md#documentation)
