# laranail/username-history

[![Tests](https://github.com/laranail/username-history/actions/workflows/run-tests.yml/badge.svg)](https://github.com/laranail/username-history/actions/workflows/run-tests.yml)
[![Static analysis](https://github.com/laranail/username-history/actions/workflows/phpstan.yml/badge.svg)](https://github.com/laranail/username-history/actions/workflows/phpstan.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

`laranail/username-history` is not published to Packagist, so there is no registry-version badge to show: see [Install](#install).

> Track an account's username changes: who held which handle and when, a reserve window that stops a released handle being taken at once, a change cooldown, and a forced-rename flag, as relations on your user model behind a swappable store.

Targets PHP `^8.4.1 || ^8.5` on Laravel `^13`. No dependencies beyond `illuminate/*` and the laranail foundation. The counterpart of [`laranail/password-history`](https://github.com/laranail/password-history).

## Install

```bash
composer require laranail/username-history
php artisan migrate
```

laranail packages resolve through git VCS repositories; see [Installation](docs/installation.md) for the
`repositories` entries.

## Quick start guide and usage

### Getting started

1. Add the `HasUsernameHistory` trait to your user model. The `php artisan migrate` from Install has
   already created `username_histories` and `username_states`; nothing is added to your `users` table.
2. Optionally publish the config to set the windows (`LARANAIL_USERNAME_HISTORY_RESERVE_DAYS`, default
   `30`; `LARANAIL_USERNAME_HISTORY_CHANGE_EVERY_DAYS`, default `0`):

   ```bash
   php artisan vendor:publish --tag=laranail::username-history-config
   ```

### Usage

```php
use Simtabi\Laranail\UsernameHistory\Concerns\HasUsernameHistory;

class User extends Authenticatable
{
    use HasUsernameHistory;          // the whole integration; column is `username`
}

$user->update(['username' => 'kofi']);        // tracked: 'ama' is released, 'kofi' is stamped
$user->changeUsername('esi');                 // atomic, and enforces the cooldown and the window

$user->previousUsernames();                   // list<UsernameRelease>, newest first
$user->usernameChangeAllowedAt();             // null when they may change now
$user->usernameHistory;                       // MorphMany, eager-loadable
$user->usernameState;                         // MorphOne
```

```php
// Registration and the profile form:
'username' => ['required', 'unique:users', new UsernameNotReserved],                    // signup
'username' => ['required', new UsernameNotReserved($user), new UsernameChangeAllowed($user)],   // change
```

With [`laranail/validation`](https://github.com/laranail/validation) installed, the fluent builder gains
the same rules: `FluentRule::username()->notReserved($user)->changeable($user)`.

Three properties are tested: a released handle is **refused to other accounts** for the reserve window
and never to the account that released it, a change is written **with its history in one transaction**,
and `UsernameChanged` carries **no handle**, so a listener cannot rebuild the record in a log.

## <a name="documentation"></a>Documentation

### Guides

- [Installation](docs/installation.md) — requirements, VCS repositories, the migrations
- [Getting started](docs/getting-started.md) — the trait, what is tracked, `changeUsername()`, the rules
- [Configuration](docs/configuration.md) — the two windows, the failure policy, every key
- [Architecture](docs/architecture.md) — why clear text, why a window, why two tables, why tenant-scoped
- [Release](docs/release.md) — versioning and tags

### Reference

- [The store contract](docs/tools/store.md) — `UsernameHistoryStore`, `UsernameStateStore`, the Eloquent default
- [Username state](docs/tools/username-state.md) — the snapshot, origin, cooldown, forced change
- [The rules](docs/tools/rules.md) — `UsernameNotReserved`, `UsernameChangeAllowed`, the validation macros
- [Events and hooks](docs/tools/events.md) — what is hooked, and `UsernameChanged`
- [`RequireUsernameChange`](docs/tools/middleware.md) — hold a flagged account at the rename form
- [Relationships](docs/tools/relationships.md) — the morph relations, the scopes, relation versus store
- [`laranail::username-history.prune`](docs/tools/prune.md) — the schedulable keep-N sweep
- [Rollback](docs/tools/rollback.md) — why `migrate:rollback` refuses outside development

### Recipes

- [Registration and the profile form](docs/recipes/registration-and-profile.md) · [Forcing a rename](docs/recipes/forced-rename.md) · [Using it with authkit](docs/recipes/authkit.md) · [Redirecting an old handle](docs/recipes/old-handle-redirects.md) · [Multi-tenancy](docs/recipes/tenancy.md) · [Your own store](docs/recipes/custom-store.md)

## Sister packages

- [`laranail/password-history`](https://github.com/laranail/password-history) — the same idea for passwords
- [`laranail/authkit`](https://github.com/laranail/authkit) — the authentication stack with its own username history behind an interface
- [`laranail/validation`](https://github.com/laranail/validation) — the fluent rule builder both compose into

## Contributing & security

See [CONTRIBUTING.md](CONTRIBUTING.md); report vulnerabilities per [SECURITY.md](SECURITY.md).

## License

MIT © Simtabi LLC. See [LICENSE](LICENSE).
