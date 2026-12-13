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

## Why policies are pure and availability is not

A policy sees one string and answers with violations, so a form can show "too short" with no query,
a generator can discard a candidate cheaply, and a test needs no database. Taken and reserved depend
on other accounts, so they live in `Availability`, behind an interface, and the API reports both as
one answer. Violations carry a code and numbers, never the candidate or a configured term, so a
message cannot teach a user which word is on a list.

## Why one builder, one profile

Config arrays and code both go through `UsernameBuilder` and produce an immutable `UsernameProfile`.
A bad pattern, an impossible length or a generated separator the profile forbids fails when the
profile is built, not at the first candidate. A model chooses a profile by name; nothing else varies.

## Why generation is a stream

A style yields candidates best first and may never end. The generator fits, normalises and checks
each one, and the attempt budget ends it. A style knows nothing of policies or availability, so a new
style is a few lines. The randomness is an injected `Random\Randomizer`, so a test can seed it.

## Why the API and alerts are off by default

A package that mails people or answers anonymous availability queries unasked is a surprise. Both
are one setting away, and the API's guest routes are an enumeration oracle by nature, so they ship
throttled and are documented as such.

## What this package is not

Not a replacement for a unique index (availability is a read, and two requests can race), and not a
redirect service. Format rules live in profiles here; `laranail/validation`'s `username()` rule and
its reserved list are used when installed rather than duplicated.

---

[← Docs index](../README.md#documentation)
