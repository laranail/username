# laranail/username

[![Tests](https://github.com/laranail/username/actions/workflows/run-tests.yml/badge.svg)](https://github.com/laranail/username/actions/workflows/run-tests.yml)
[![Static analysis](https://github.com/laranail/username/actions/workflows/phpstan.yml/badge.svg)](https://github.com/laranail/username/actions/workflows/phpstan.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

`laranail/username` is not published to Packagist, so there is no registry-version badge to show: see [Install](#install).

> Everything an account's username needs: a configurable builder with policies and named profiles, generation in several styles, availability checks, history and tracking with a reserve window and a change cooldown, events, hooks, alerts and an optional REST API, all as one trait on your user model.

Targets PHP `^8.5` on Laravel `^13`. No dependencies beyond `illuminate/*` and the laranail foundation. Counterpart of [`laranail/password`](https://github.com/laranail/password).

## Install

```bash
composer require laranail/username
php artisan migrate
```

laranail packages resolve through git VCS repositories; see [Installation](docs/installation.md) for the
`repositories` entries.

## Quick start guide and usage

### Getting started

1. Add the `HasUsername` trait to your user model. The `php artisan migrate` from Install has
   already created `username_histories` and `username_states`; nothing is added to your `users` table.
2. Optionally publish the config to set the windows (`LARANAIL_USERNAME_RESERVE_DAYS`, default
   `30`; `LARANAIL_USERNAME_CHANGE_EVERY_DAYS`, default `0`):

   ```bash
   php artisan vendor:publish --tag=laranail::username-config
   ```

### Usage

```php
use Simtabi\Laranail\Username\Concerns\HasUsername;
use Simtabi\Laranail\Username\Contracts\UsernameHolder;

class User extends Authenticatable implements UsernameHolder
{
    use HasUsername;          // the whole integration; column is `username`
}

$user->update(['username' => 'kofi']);        // tracked: 'ama' is released, 'kofi' is stamped
$user->changeUsername('esi');                 // policies, availability, cooldown, window, hooks, one transaction

$user->previousUsernames();                   // list<UsernameRelease>, newest first
$user->usernameChangeAllowedAt();             // null when they may change now
```

```php
$manager = app(UsernameManager::class);

$manager->check('Kofi.Mensah', $user);                                    // violations + Available | Taken | Reserved
$manager->generate(new GenerationInput(name: 'Ada Lovelace'));            // 'ada.lovelace'
$manager->suggest(new GenerationInput(name: 'Ada Lovelace'), count: 5);   // five free, valid handles

app(ProfileRegistry::class)->define('handle', fn (UsernameBuilder $b) => $b
    ->length(2, 15)->separators('_')->reserve(['payroll'])->block(['rude'])->style('words'));
```

```php
// Forms:
'username' => ['required', new UsernameMatchesProfile($manager), new UsernameIsAvailable($availability, $user)],
```

With [`laranail/validation`](https://github.com/laranail/validation) installed, the fluent builder gains
the same rules: `FluentRule::username()->notReserved($user)->changeable($user)`.

Off until you turn them on: **generation on create** (`generation.on_create`), **alerts** by mail or
database (`alerts.enabled`) and the **REST API** (`api.enabled`).

Four properties are tested: a released handle is **refused to other accounts** for the reserve window
and never to the account that released it, a change is written **with its history in one transaction**,
policy errors and the API **never name a reserved word or another account**, and events carry **no handle**.

## <a name="documentation"></a>Documentation

### Guides

- [Installation](docs/installation.md) — requirements, VCS repositories, the migrations
- [Getting started](docs/getting-started.md) — the trait, what is tracked, `changeUsername()`, the rules
- [Configuration](docs/configuration.md) — every key: windows, profiles, reserved names, generation, alerts, API
- [Architecture](docs/architecture.md) — why clear text, why a window, why two tables, why policies are pure
- [Release](docs/release.md) — versioning and tags

### Reference

- [Policies and the builder](docs/tools/policies-and-builder.md) — profiles, the fluent `UsernameBuilder`, the five policies, your own
- [Generating usernames](docs/tools/generation.md) — styles, the generator, generate-on-create
- [Availability](docs/tools/availability.md) — `check()`, taken versus reserved, the rules
- [Hooks](docs/tools/hooks.md) — `beforeChange` (may veto), `afterChange`, `afterGenerate`
- [Alerts](docs/tools/alerts.md) — notifying the holder of a change or a forced rename
- [REST API](docs/tools/api.md) — availability, suggestions and the account's own username
- [Events](docs/tools/events.md) — `UsernameChanged`, `UsernameChangeRequired`, `UsernameGenerated`
- [The store contract](docs/tools/store.md) — `UsernameHistoryStore`, `UsernameStateStore`, the Eloquent default
- [Username state](docs/tools/username-state.md) — the snapshot, origin, cooldown, forced change
- [The history rules](docs/tools/rules.md) — `UsernameNotReserved`, `UsernameChangeAllowed`, the validation macros
- [`RequireUsernameChange`](docs/tools/middleware.md) — hold a flagged account at the rename form
- [Relationships](docs/tools/relationships.md) — the morph relations, the scopes, relation versus store
- [Lookalikes and invisible characters](docs/tools/confusables.md) — NFKC, mixed scripts, the skeleton check
- [Claims and deletion holds](docs/tools/claims-and-holds.md) — a vetted account holds a reserved name; deleted handles stay reserved
- [Artisan commands](docs/tools/commands.md) — `check`, `backfill`, `import-authkit`, `claim`, `release`
- [`laranail::username.import-authkit`](docs/tools/import-authkit.md) — copy authkit's history in, keeping cooldowns
- [`laranail::username.prune`](docs/tools/prune.md) — the schedulable keep-N sweep
- [Rollback](docs/tools/rollback.md) — why `migrate:rollback` refuses outside development

### Recipes

- [A sign-up flow with suggestions](docs/recipes/signup-flow.md) · [Registration and the profile form](docs/recipes/registration-and-profile.md) · [Forcing a rename](docs/recipes/forced-rename.md) · [Using it with authkit](docs/recipes/authkit.md) · [Redirecting an old handle](docs/recipes/old-handle-redirects.md) · [Multi-tenancy](docs/recipes/tenancy.md) · [Your own store](docs/recipes/custom-store.md) · [Signing in by username](docs/recipes/login-by-username.md) · [An availability input](docs/recipes/availability-input.md) · [Rewriting references](docs/recipes/rewrite-references.md)

## Sister packages

- [`laranail/password`](https://github.com/laranail/password) — the same idea for passwords
- [`laranail/authkit`](https://github.com/laranail/authkit) — the authentication stack with its own username history behind an interface
- [`laranail/validation`](https://github.com/laranail/validation) — the fluent rule builder both compose into

## Contributing & security

See [CONTRIBUTING.md](CONTRIBUTING.md); report vulnerabilities per [SECURITY.md](SECURITY.md).

## License

MIT © Simtabi LLC. See [LICENSE](LICENSE).
