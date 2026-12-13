# Architecture

Small package, six deliberate shapes. It is the username counterpart of
[`laranail/password-history`](https://github.com/laranail/password-history) and deliberately keeps its
shape, so a developer who knows one knows the other; the differences below are the ones a username
forces.

## Why the values are kept in clear

A password history keeps hashes, because a hash answers the only question asked of it. A username is
not a secret, and the question asked here, *did somebody else release this recently?*, is about the
handle itself. A digest would answer only equality against a guess, which is what the table exists to
check anyway. The privacy bound is therefore time and count, not obscurity: keep-N and the reserve
window bound how long a released handle lingers, and the deletion purge removes it with the account.

## Why a reserve window

A handle somebody gave up still points at them in other people's links, screenshots and memories.
Handing it to a stranger at once is an impersonation surface the database's uniqueness constraint
cannot see, because the old row is gone from `users`. Platforms differ on this: GitHub
[documents](https://docs.github.com/en/account-and-profile/concepts/username-changes) that a changed
username becomes available for anyone to claim, and that links to the old name are not redirected for
profiles. The window is the application's choice, `0` to `n` days, and `0` is a supported answer.

The window never bypasses itself through pruning: keep-N will not remove a release still inside it,
because removing one would release the handle early.

## Why two tables, not one

`username_states` holds one row per account; `username_histories` holds many. Folding them needs a
discriminator plus a partial unique index, and no portable migration expresses that across sqlite,
mysql and pgsql. The state is not derived from the newest release either: a forced rename must be
settable on an account that has released nothing.

`set_at` appears in both tables with different owners, and that is deliberate. On the state row it
describes the username that is current now; on a release it describes the handle *that row holds*,
copied across as it was released. A release reads: set at `set_at`, origin `origin`, released at
`released_at`.

## Why the archive holds no live username

A release is written only once a handle has **stopped** being current. The current username stays in
the application's own table, so this package never becomes a second copy of it that can drift.

## Why tracking rides the model's own events

The trait listens to `created`, `updated` and `deleted` on the model, so adding it is the whole
integration and there is no observer to register and no config key naming a model. `changeUsername()`
is the atomic path: it opens the transaction the hooks then run inside, which is also why the
`UsernameChanged` event implements `ShouldDispatchAfterCommit` and a queued listener cannot run before
the change is visible.

## Why the reserve window is scoped by tenant, and nothing else is

Every query about an account's own rows stays keyed on `(user_type, user_id)`, so the purge and the
prune sweep find rows written under a tenancy context that is no longer the active one. The one lookup
that asks about **other** accounts' rows, the reserve window, stays inside the asker's tenant, because
the same handle in two tenants belongs to two people. `tenant_id` is also kept out of the state
table's unique index: NULL is not equal to NULL, so the default, non-tenant installation would accept
unlimited duplicate rows.

## What this package is not

Not a format check (that is `laranail/validation`'s `username()` rule, with its reserved-name list),
not a uniqueness check (`Rule::unique` and a unique index), and not a redirect service. It remembers
who held what, and when.

---

[← Docs index](../README.md#documentation)
