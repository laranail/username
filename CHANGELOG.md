# Changelog

All notable changes to `laranail/username-history` are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Initial release: track an account's username changes, the counterpart of `laranail/password-history`.
  - **`HasUsernameHistory`**, the whole integration: tracks the model's own `created`, `updated` and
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
    middleware for a forced rename; the `laranail::username-history.prune` command.
  - **Swappable stores** behind `UsernameHistoryStore` and `UsernameStateStore`, a `TenantResolver`
    seam, and the shared migration guard on both migrations' `down()`.
