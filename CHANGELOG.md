# Changelog

All notable changes to `laranail/username` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.2.0] - 2026-12-15

### Changed

- The counterpart package this one is modelled on is now `laranail/password`.
  `laranail/password-history` was merged into it, so the links in the README, the credits and
  the architecture notes point at the repository that exists rather than one that is being
  retired. Nothing in this package's behaviour changes.
- **PHP floor raised to `^8.5`** (was `^8.4.1 || ^8.5`). The test matrix is now 8.5 (required) and 8.6 (informational), and the 8.4-only step that dropped `laranail/validation` is gone.

### Added

- **`api.guest_rules`**: extra validation rules for the guest availability and suggestion routes, keyed by input field, so an application can put a challenge in front of the enumeration oracle (for example `['captcha' => ['laranail_captcha']]` with laranail/captcha). Empty by default; built-in fields cannot be replaced; the package depends on no challenge provider.
- **`laranail::username.import-authkit` carries cooldowns as well as history.** It is now a dry run unless `--apply` (`--dry-run` is still accepted), reads accounts in chunks and resumes with `--after`, stamps a state row (from `username_set_at`, else the newest release) so the cooldown carries over, even for an account with no releases, and reports counts against authkit's table size. Writes go through the new optional `UsernameHistoryImport` capability on the shipped store, which keeps original release instants. Behaviour change: the bare command no longer writes.
- A test that signs in through the real Laravel Fortify `/login` route with `LoginByUsername`, by current username and by email, and refuses a released handle. `laravel/fortify` is a `require-dev` dependency for it; the package itself still does not require it.
- **Hardening and the rest of the gap list** (all on the existing tables plus two migrations):
  - **Lookalikes**: `NormalisationPolicy` and `ScriptsPolicy` on unicode profiles (invalid encoding, invisible characters, NFKC, mixed scripts), and a stored `skeleton` so a lookalike of a held or reserved handle is `Taken` or `Reserved` (`confusables.enabled`).
  - **Anti-enumeration**: the `laranail-username` rate limiter (`api.limits`), `api.min_response_ms` padding, and `suggest` on the availability endpoint.
  - **Reserved routes**: the first segment of every registered route is reserved (`reserved.routes`, `reserved.routes_except`).
  - **Old handles**: `whereUsername`, `whereFormerUsername`, `findByUsername`, opt-in route binding (`usernameFollowsRenames`), and the `laranail-username-redirect` 301 middleware.
  - **References**: `UsernameHooks::rewriteReferences()` with the `RewritesUsernameReferences` contract and a queued job.
  - **Display versus canonical**: `displayUsername()`, `canonicalUsername()`, `previouslyKnownAs()`.
  - **Audit**: `changeUsername(..., ?Authenticatable $by, ?string $reason)` records who and why on the release; `UsernameRelease` gains `changedByType`, `changedById`, `reason`; `UsernameRefused` event (reason and codes, never the handle); `UsernameChangeRefused::$reason`.
  - **Claims and holds**: `UsernameClaims`, `laranail::username.claim`, `hold_after_delete_days`, `laranail::username.release`.
  - **Commands**: `check`, `backfill`, `import-authkit`, `claim`, `release`; `prune` also sweeps expired holds.
  - **Integration**: `LoginByUsername` for Fortify and an `availability` Blade component.
  - Contract changes: `UsernameStateStore::usernameChanged()` takes an optional `UsernameChangeContext`; `UsernameManager` takes `UsernameClaims`; optional `UsernameReservations` capability on the store (custom stores keep working without it).
- **`laranail/authkit` adapter**: `AuthKitUsernameHistory` answers authkit's `UsernameHistoryInterface` from this package's stores, and `ForwardAuthKitUsernameChanged` re-announces authkit's event as this package's `UsernameChanged` (origin `chosen`, no handle). Off by default (`LARANAIL_USERNAME_AUTHKIT`), bound once at boot only when authkit is installed, and authkit stays a `suggest`.
- Initial release: everything an account's username needs, the counterpart of `laranail/password-history`.
  - **Policies and profiles**: a fluent `UsernameBuilder` (and the same as config) producing an immutable
    profile of length, character, reserved-word, blocked-term and pattern policies; violations carry a
    code and never a candidate or a configured term.
  - **Generation**: `name`, `email`, `words` and `random` styles, custom styles through `StyleRegistry`,
    an injected `Randomizer`, generate-on-create recorded with the `Generated` origin.
  - **Availability**: `UsernameManager::check()` reads taken (soft-deleted included) and reserved,
    and never counts the asking account against itself.
  - **Hooks** (`beforeChange` may veto, `afterChange`, `afterGenerate`), **events**
    (`UsernameChangeRequired`, `UsernameGenerated` beside `UsernameChanged`) and queued **alerts**.
  - **REST API**, off by default: availability and suggestions for guests, the account's own username
    and history behind authentication; routes named `laranail-username.*`.
  - History and tracking:
  - **`HasUsername`**, the whole integration: tracks the model's own `created`, `updated` and
    `deleted` events, exposes `usernameHistory()` (morph-many) and `usernameState()` (morph-one),
    and answers `previousUsernames()`, `usernameChangedAt()`, `usernameSnapshot()`, `hasHeldUsername()`
    and `changeUsername()`, the atomic path that also enforces the cooldown and the reserve window.
    The column is `usernameColumn()` on the model, not a config key.
  - **Two tables**: `username_histories` (one row per released username, with the `set_at` and
    `origin` of the handle it held) and `username_states` (one row per account, enforced by a unique
    index). No column is added to the application's own `users` table.
  - **A reserve window** (`reserve_days`, default 30) that refuses a released handle to every other
    account, scoped by tenant, and a **cooldown** (`change_every_days`, default 0) that runs only from
    a holder-chosen handle. Pruning never removes a release the window still holds.
  - **Rules**: `UsernameNotReserved` and `UsernameChangeAllowed`, with `->notReserved()` and
    `->changeable()` macros on `laranail/validation`'s `username()` builder when it is installed.
  - **`UsernameChanged`**, dispatched after commit and carrying no handle; **`RequireUsernameChange`**
    middleware for a forced rename; the `laranail::username.prune` command.
  - **Swappable stores** behind `UsernameHistoryStore` and `UsernameStateStore`, a `TenantResolver`
    seam, and the shared migration guard on both migrations' `down()`.
