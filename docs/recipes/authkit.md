# Using it with laranail/authkit

`laranail/authkit` keeps its own username history by default, behind `UsernameHistoryInterface`, in its own
table. This package covers the same ground as a standalone, store-backed package, the way
`laranail/password` does for passwords, and ships an adapter that puts it behind that interface.

## The two are not the same shape, so read this before switching

| | authkit's own | this package |
|---|---|---|
| Account key | a digest of guard and identifier | a morph (`user_type`, `user_id`) |
| Cooldown reads | `users.username_set_at` | the state row's `set_at` |
| Reserve window | `usernames.reserve_days` | `reserve_days` |
| Origin of a handle | not kept | `chosen`, `generated`, `admin` |
| Forced rename | not kept | `requireUsernameChange()` |
| Tenancy | none | `tenant_id`, window scoped by it |
| Event | `UsernameChanged` (ids only) | `UsernameChanged` (ids and origin) |

The two events share a short name and live in different namespaces. Listen to one, not both.

## Switching authkit to this package

The adapter ships in this package and is off until you ask for it. It needs `laranail/authkit` installed
(this package only suggests it) and one setting:

```dotenv
LARANAIL_USERNAME_AUTHKIT=true
```

With that on, `UsernameHistoryInterface` resolves to `AuthKitUsernameHistory` instead of authkit's own
service. The provider looks for authkit once, while booting, and binds then, so it replaces authkit's
binding whichever provider registered first. Without the setting, or without authkit, nothing is bound
and nothing changes.

```php
// What authkit's profile action does, and what the adapter answers at each step
$history->rule($user);                     // UsernameNotReserved($user), or null with history off
$history->changeAllowedAt($user);          // the state row's cooldown
$history->remember($user, $previous);      // usernameChanged($user, $previous, Chosen), in authkit's transaction
// ... authkit writes the new column ...
$history->heldByAnother($handle, $user);   // the reserve window, never against the asker's own handles
$history->changedAt($user);                // the releases' instants, newest first, at most 100
$history->forget($user);                   // archive and state row, on account deletion
```

`laranail.authkit.usernames.history` still gates it, as it gates authkit's own: off, the rule is null, the
timeline is null, nothing is reserved and nothing is archived. `remember()` still stamps the state row,
because authkit's cooldown works with history off and reads the moment of choosing from there.

### What maps to what

| authkit | here |
|---|---|
| a handle remembered by `remember()` | a release, with the `set_at` and origin of the handle it was |
| the origin of a handle (authkit keeps none) | `UsernameOrigin::Chosen`: the only writer is the holder editing their profile |
| authkit's `UsernameChanged` (ids, time) | forwarded as this package's `UsernameChanged` with origin `chosen`; no handle in either |
| `usernames.reserve_days`, `keep`, `change_every_days` | `laranail.username.reserve_days`, `keep`, `change_every_days`; authkit's keys of those names are **not read** once the adapter is on |
| `authkit_username_history` | `username_histories`; authkit's rows are **not read or moved** |

The forwarding listener skips a model that uses `HasUsername`: its `updated` hook already dispatched this
package's event for the same save, and a second one would alert the holder twice. For such a model the
trait also archives on every change, so authkit's `usernames.history` flag does not stop archiving.

### Before you switch

- **Existing history is not carried over by switching.** An account with no state row has no cooldown until
  its next change, and a handle authkit already holds in its own table stops being reserved. Run
  `laranail::username.import-authkit --apply` first (below).
- **Choose one set of windows.** Configure `laranail.username.*`; the equivalent authkit keys stop mattering.
- **Listen to one `UsernameChanged`.** The two share a short name and live in different namespaces.

The contract tests keep two verbatim copies of the authkit files the adapter names, so the package suite
runs without authkit installed; `AuthKitDriftTest` compares them with a sibling `authkit` checkout (or
`AUTHKIT_PATH`) and fails when they differ.

## Importing authkit's existing history

Before switching the adapter on, copy what authkit already holds so no handle is released by the switch:

```bash
php artisan laranail::username.import-authkit           # dry run, the default
php artisan laranail::username.import-authkit --apply
```

It keeps authkit's release instants, stamps a state row from each account's newest release so the cooldown
carries over, and is safe to rerun; see [the command's page](../tools/import-authkit.md).

The adapter path passes no incoming handle, so rows it records carry no lookalike skeleton; the import fills one.

---

[← Docs index](../../README.md#documentation)
